using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Net;
using System.Runtime.InteropServices;
using System.Text.RegularExpressions;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Win32;

namespace OtoCloud
{
    /// <summary>
    /// The small OtoCloud icon beside the clock. It keeps two hidden programs running: the pages
    /// on this laptop, and the sync with the website. It also puts updates in place.
    /// </summary>
    static class Tray
    {
        static Installation here;
        static NotifyIcon icon;
        static ToolStripMenuItem updateItem;
        static Process pages, sync;
        static DateTime pagesTried, syncTried;
        static bool updating;
        static IntPtr job;

        [STAThread]
        static int Main(string[] args)
        {
            here = new Installation(Path.GetDirectoryName(Application.ExecutablePath));
            Application.EnableVisualStyles();
            if (Array.IndexOf(args, "--uninstall") >= 0) return Uninstall();
            var background = Array.IndexOf(args, "--background") >= 0;
            if (here.Current == null) { MessageBox.Show("OtoCloud is not installed completely. Please run the setup again.", "OtoCloud"); return 1; }

            bool first;
            using (var running = new Mutex(true, here.Name("running"), out first))
            {
                if (!first) { if (!background) OpenPages(); return 0; }
                using (var quit = new EventWaitHandle(false, EventResetMode.AutoReset, here.Name("quit")))
                {
                    job = Job.Create();
                    Run(background, quit);
                }
            }
            return 0;
        }

        static void Run(bool background, EventWaitHandle quit)
        {
            var menu = new ContextMenuStrip();
            menu.Items.Add("Open OtoCloud", null, (s, e) => OpenPages()).Font = new Font(menu.Font, FontStyle.Bold);
            updateItem = new ToolStripMenuItem("Install the update now", null, (s, e) => Update()) { Visible = false };
            menu.Items.Add(updateItem);
            menu.Items.Add("Quit", null, (s, e) =>
            {
                if (MessageBox.Show("Without this program OtoCloud does not work on this laptop, and entries are not sent to the website. Quit anyway?", "OtoCloud", MessageBoxButtons.YesNo, MessageBoxIcon.Warning, MessageBoxDefaultButton.Button2) == DialogResult.Yes) Application.Exit();
            });
            icon = new NotifyIcon { Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath), Text = "OtoCloud on this laptop", ContextMenuStrip = menu, Visible = true };
            icon.DoubleClick += (s, e) => OpenPages();

            here.Log("Started, version " + here.Current);
            try { File.Delete(here.Program + ".old"); } catch (Exception) { }
            // Right after Windows started nobody is working yet.
            if (background && UpdateReady() != null) Update();
            Watch();
            here.RemoveOldVersions();
            if (!background) ThreadPool.QueueUserWorkItem(_ => { WaitForPages(); OpenPages(); });

            var timer = new System.Windows.Forms.Timer { Interval = 2000 };
            timer.Tick += (s, e) =>
            {
                if (quit.WaitOne(0)) { Application.Exit(); return; }
                if (updating) return;
                Watch();
                var ready = UpdateReady() != null;
                updateItem.Visible = ready;
                if (ready && IdleMinutes() >= 15) Update();
            };
            timer.Start();
            Application.Run();

            timer.Stop();
            icon.Visible = false;
            Stop();
            here.Log("Stopped");
        }

        /// <summary>Starts what is not running, at most every ten seconds.</summary>
        static void Watch()
        {
            var version = here.Current;
            if ((pages == null || pages.HasExited) && DateTime.UtcNow - pagesTried > TimeSpan.FromSeconds(10))
            {
                if (pages != null) here.Log("The pages stopped with code " + pages.ExitCode);
                pagesTried = DateTime.UtcNow;
                pages = Child(version, "-S 127.0.0.1:" + here.Port + " -t public laptop.php");
            }
            if ((sync == null || sync.HasExited) && DateTime.UtcNow - syncTried > TimeSpan.FromSeconds(10))
            {
                syncTried = DateTime.UtcNow;
                sync = Child(version, "artisan offline:work");
            }
        }

        static Process Child(string version, string arguments)
        {
            var process = here.Start(version, arguments, false);
            // They end together with this program, however it ends.
            Job.Add(job, process);
            return process;
        }

        static void Stop()
        {
            foreach (var process in new[] { sync, pages })
                try { if (process != null && !process.HasExited) { process.Kill(); process.WaitForExit(5000); } } catch (Exception e) { here.Log(e.Message); }
            sync = pages = null;
            syncTried = pagesTried = DateTime.MinValue;
        }

        static bool Answers()
        {
            try
            {
                var request = (HttpWebRequest)WebRequest.Create("http://127.0.0.1:" + here.Port + "/up");
                request.Timeout = 3000;
                request.Proxy = null;
                using (var answer = (HttpWebResponse)request.GetResponse()) return answer.StatusCode == HttpStatusCode.OK;
            }
            catch (WebException) { return false; }
        }

        static bool WaitForPages()
        {
            for (var i = 0; i < 60; i++) { if (Answers()) return true; Thread.Sleep(500); }
            here.Log("The pages do not answer on port " + here.Port);
            icon.ShowBalloonTip(10000, "OtoCloud", "OtoCloud cannot start its pages. Please restart the laptop.", ToolTipIcon.Error);
            return false;
        }

        static void OpenPages()
        {
            try { Process.Start(here.Link); }
            catch (Exception e) { here.Log("No browser: " + e.Message); MessageBox.Show("Open this link in your browser:\n" + here.Link, "OtoCloud"); }
        }

        // ---- updates (downloaded and checked by app/Offline/Updater.php) ----

        static string UpdateDir { get { return Path.Combine(here.Storage, @"app\update"); } }

        static string UpdateReady()
        {
            var file = Path.Combine(UpdateDir, "ready.json");
            if (!File.Exists(file)) return null;
            try
            {
                var version = Regex.Match(File.ReadAllText(file), "\"version\"\\s*:\\s*\"([0-9.]+)\"").Groups[1].Value;
                return version != "" && version != here.Current && File.Exists(Path.Combine(UpdateDir, "otocloud-laptop.zip")) ? version : null;
            }
            catch (IOException) { return null; }
        }

        static void Update()
        {
            var version = UpdateReady();
            if (version == null || updating) return;
            updating = true;
            here.Log("Updating to " + version);
            icon.ShowBalloonTip(5000, "OtoCloud", "OtoCloud is being updated. This takes about a minute.", ToolTipIcon.Info);
            Stop();
            var restart = false;
            try
            {
                using (var package = File.OpenRead(Path.Combine(UpdateDir, "otocloud-laptop.zip"))) here.AddVersion(package, version, _ => Application.DoEvents());
                here.Current = version;
                // A running program can be renamed, but not replaced.
                File.Delete(here.Program + ".old");
                File.Move(here.Program, here.Program + ".old");
                File.Copy(Path.Combine(here.VersionDir(version), "OtoCloud.exe"), here.Program);
                restart = true;
                here.Log("Updated to " + version);
            }
            catch (Exception e)
            {
                here.Log("The update failed, the old version stays: " + e);
                if (!File.Exists(here.Program) && File.Exists(here.Program + ".old")) File.Copy(here.Program + ".old", here.Program);
                // Tried again after a day (Updater.php).
                File.WriteAllText(Path.Combine(UpdateDir, "failed.json"), "{\"version\":\"" + version + "\"}");
            }
            foreach (var file in new[] { "ready.json", "otocloud-laptop.zip" }) try { File.Delete(Path.Combine(UpdateDir, file)); } catch (IOException) { }
            updating = false;
            if (restart)
            {
                Process.Start(new ProcessStartInfo("cmd.exe", "/c timeout /t 3 /nobreak >nul & start \"\" \"" + here.Program + "\" --background") { CreateNoWindow = true, UseShellExecute = false });
                Environment.ExitCode = 0;
                icon.Visible = false;
                Environment.Exit(0);
            }
        }

        [StructLayout(LayoutKind.Sequential)]
        struct LastInput { public uint Size; public uint Time; }

        [DllImport("user32.dll")]
        static extern bool GetLastInputInfo(ref LastInput info);

        static double IdleMinutes()
        {
            var info = new LastInput { Size = (uint)Marshal.SizeOf(typeof(LastInput)) };
            return GetLastInputInfo(ref info) ? unchecked((uint)Environment.TickCount - info.Time) / 60000.0 : 0;
        }

        // ---- removing OtoCloud ----

        static int Uninstall()
        {
            var answer = MessageBox.Show("This removes OtoCloud and all data of the clinic from this laptop. Everything that was sent to the website stays there.\n\n" +
                "Entries that were not sent yet are lost. First open OtoCloud and check that it says \"Everything is sent\".\n\nRemove OtoCloud now?",
                "Remove OtoCloud", MessageBoxButtons.YesNo, MessageBoxIcon.Warning, MessageBoxDefaultButton.Button2);
            if (answer != DialogResult.Yes) return 1;
            if (!here.Quit()) { MessageBox.Show("OtoCloud is still running. Please restart the laptop and try again.", "OtoCloud"); return 1; }
            foreach (var folder in new[] { Environment.SpecialFolder.DesktopDirectory, Environment.SpecialFolder.Startup, Environment.SpecialFolder.Programs })
                File.Delete(Path.Combine(Environment.GetFolderPath(folder), "OtoCloud.lnk"));
            Registry.CurrentUser.DeleteSubKeyTree(@"Software\Microsoft\Windows\CurrentVersion\Uninstall\OtoCloudClinic", false);
            // Only what the setup and this program made; the folder itself goes when nothing else is in it.
            foreach (var dir in new[] { "v", "data" })
                if (Directory.Exists(Path.Combine(here.Root, dir))) Directory.Delete(Path.Combine(here.Root, dir), true);
            foreach (var file in new[] { "current.txt", "helper.json", "OtoCloud.exe.old" }) File.Delete(Path.Combine(here.Root, file));
            Process.Start(new ProcessStartInfo("cmd.exe", "/c timeout /t 3 /nobreak >nul & del \"" + here.Program + "\" & rmdir \"" + here.Root + "\"") { CreateNoWindow = true, UseShellExecute = false, WorkingDirectory = Path.GetTempPath() });
            MessageBox.Show("OtoCloud was removed from this laptop.", "OtoCloud");
            return 0;
        }
    }

    /// <summary>A Windows "job": closes the programs in it when this program ends, even by a crash.</summary>
    static class Job
    {
        [StructLayout(LayoutKind.Sequential)]
        struct Basic { public long A, B; public uint Flags; public UIntPtr C, D; public uint E; public UIntPtr F; public uint G, H; }
        [StructLayout(LayoutKind.Sequential)]
        struct Io { public ulong A, B, C, D, E, F; }
        [StructLayout(LayoutKind.Sequential)]
        struct Extended { public Basic Basic; public Io Io; public UIntPtr A, B, C, D; }

        [DllImport("kernel32.dll", CharSet = CharSet.Unicode)]
        static extern IntPtr CreateJobObject(IntPtr security, string name);
        [DllImport("kernel32.dll")]
        static extern bool SetInformationJobObject(IntPtr job, int kind, ref Extended info, int length);
        [DllImport("kernel32.dll")]
        static extern bool AssignProcessToJobObject(IntPtr job, IntPtr process);

        public static IntPtr Create()
        {
            var job = CreateJobObject(IntPtr.Zero, null);
            var info = new Extended();
            info.Basic.Flags = 0x2000; // kill on close
            SetInformationJobObject(job, 9, ref info, Marshal.SizeOf(typeof(Extended)));
            return job;
        }

        public static void Add(IntPtr job, Process process) { AssignProcessToJobObject(job, process.Handle); }
    }
}
