using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Linq;
using System.Net;
using System.Net.Sockets;
using System.Reflection;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Win32;

namespace OtoCloud
{
    /// <summary>
    /// OtoCloud-Setup.exe: installs OtoCloud for the signed-in Windows user, or updates it. The
    /// whole program is inside this file, so it also works from a USB stick without internet.
    ///   /silent        no window        /dir=...       another folder (for tests)
    ///   /port=...      another port     /noshortcuts   no icons, no autostart, not started
    /// </summary>
    static class Setup
    {
        [STAThread]
        static int Main(string[] args)
        {
            Func<string, string> option = name => args.Where(a => a.StartsWith("/" + name + "=")).Select(a => a.Substring(name.Length + 2)).FirstOrDefault();
            var here = new Installation(Path.GetFullPath(option("dir") ?? Installation.DefaultRoot));
            var port = option("port") == null ? here.Port : int.Parse(option("port"));
            var shortcuts = !args.Contains("/noshortcuts");

            if (args.Contains("/silent"))
            {
                try { Install(here, port, shortcuts, _ => { }); return 0; }
                catch (Exception e) { Directory.CreateDirectory(here.Data); here.Log("Setup failed: " + e); return 1; }
            }
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new SetupWindow(here, port, shortcuts));
            return 0;
        }

        public static string Version
        {
            get { using (var reader = new StreamReader(Assembly.GetExecutingAssembly().GetManifestResourceStream("version"))) return reader.ReadToEnd().Trim(); }
        }

        public static void Install(Installation here, int port, bool shortcuts, Action<int> progress)
        {
            if (!Environment.Is64BitOperatingSystem) throw new Exception("OtoCloud needs a 64-bit Windows 10 or 11.");
            Directory.CreateDirectory(here.Root);
            if (new DriveInfo(Path.GetPathRoot(here.Root)).AvailableFreeSpace < 1500000000L) throw new Exception("There is not enough free space. OtoCloud needs 1.5 GB.");
            if (!here.Quit()) throw new Exception("OtoCloud is still running. Please restart the laptop and run the setup again.");
            if (here.Current == null) CheckPort(port);

            here.WriteSettings(port);
            // Installing the version that is in use again: under another name, so nothing in use is replaced.
            var version = Version;
            if (here.Current == version) version += ".1";
            using (var package = Assembly.GetExecutingAssembly().GetManifestResourceStream("package")) here.AddVersion(package, version, p => progress(p * 85 / 100));
            here.Current = version;
            File.Copy(Path.Combine(here.VersionDir(version), "OtoCloud.exe"), here.Program, true);
            here.RemoveOldVersions();
            progress(95);

            if (shortcuts)
            {
                Shortcut(Environment.SpecialFolder.DesktopDirectory, here, "");
                Shortcut(Environment.SpecialFolder.Programs, here, "");
                Shortcut(Environment.SpecialFolder.Startup, here, "--background");
                using (var key = Registry.CurrentUser.CreateSubKey(@"Software\Microsoft\Windows\CurrentVersion\Uninstall\OtoCloudClinic"))
                {
                    key.SetValue("DisplayName", "OtoCloud (clinic laptop)");
                    key.SetValue("DisplayIcon", here.Program);
                    key.SetValue("Publisher", "OtoCloud");
                    key.SetValue("UninstallString", "\"" + here.Program + "\" --uninstall");
                    key.SetValue("NoModify", 1);
                    key.SetValue("NoRepair", 1);
                }
                Process.Start(new ProcessStartInfo(here.Program) { WorkingDirectory = here.Root });
            }
            progress(100);
        }

        static void CheckPort(int port)
        {
            var listener = new TcpListener(IPAddress.Loopback, port) { ExclusiveAddressUse = true };
            try { listener.Start(); }
            catch (SocketException) { throw new Exception("Another program on this laptop already uses the port " + port + ". Close it and run the setup again."); }
            finally { listener.Stop(); }
        }

        static void Shortcut(Environment.SpecialFolder folder, Installation here, string arguments)
        {
            dynamic shell = Activator.CreateInstance(Type.GetTypeFromProgID("WScript.Shell"));
            dynamic link = shell.CreateShortcut(Path.Combine(Environment.GetFolderPath(folder), "OtoCloud.lnk"));
            link.TargetPath = here.Program;
            link.Arguments = arguments;
            link.WorkingDirectory = here.Root;
            link.Description = "OtoCloud on this laptop, with or without internet";
            link.Save();
        }
    }

    sealed class SetupWindow : Form
    {
        readonly Label text;
        readonly ProgressBar bar;
        readonly Button go;
        bool working, done;

        public SetupWindow(Installation here, int port, bool shortcuts)
        {
            AutoScaleMode = AutoScaleMode.Dpi;
            AutoScaleDimensions = new SizeF(96, 96);
            Text = "OtoCloud Setup";
            Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
            Font = new Font("Segoe UI", 10);
            BackColor = Color.White;
            FormBorderStyle = FormBorderStyle.FixedDialog;
            MaximizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;
            ClientSize = new Size(480, 250);

            var update = here.Current != null;
            Controls.Add(new Label { Text = "OtoCloud", Font = new Font("Segoe UI Semibold", 20), ForeColor = Color.FromArgb(15, 76, 68), Location = new Point(24, 18), AutoSize = true });
            text = new Label
            {
                Location = new Point(28, 72), Size = new Size(424, 90),
                Text = update ? "OtoCloud is already on this laptop. The setup installs version " + Setup.Version + ". The clinic's data stays."
                    : "This installs OtoCloud on this laptop, so that the clinic can work without internet. Afterwards OtoCloud asks for your setup code.",
            };
            bar = new ProgressBar { Location = new Point(28, 166), Size = new Size(424, 14), Visible = false };
            go = new Button { Text = update ? "Update" : "Install", Location = new Point(332, 198), Size = new Size(120, 36), BackColor = Color.FromArgb(15, 76, 68), ForeColor = Color.White, FlatStyle = FlatStyle.Flat };
            go.FlatAppearance.BorderSize = 0;
            AcceptButton = go;
            Controls.AddRange(new Control[] { text, bar, go });
            FormClosing += (s, e) => { if (working) e.Cancel = true; };

            go.Click += (s, e) =>
            {
                if (done) { Close(); return; }
                working = true;
                go.Enabled = false;
                bar.Visible = true;
                text.Text = "Installing. This takes one or two minutes.";
                new Thread(() =>
                {
                    Exception problem = null;
                    try { Setup.Install(here, port, shortcuts, p => BeginInvoke((Action)(() => bar.Value = p))); }
                    catch (Exception x) { problem = x; Directory.CreateDirectory(here.Data); here.Log("Setup failed: " + x); }
                    BeginInvoke((Action)(() =>
                    {
                        working = false;
                        go.Enabled = true;
                        bar.Visible = false;
                        done = problem == null;
                        go.Text = done ? "Close" : "Try again";
                        text.Text = done ? "Done. OtoCloud opens in your browser now, and later from the icon on the desktop or with this link:\n" + here.Link
                            : "The setup did not finish. " + problem.Message;
                    }));
                }) { IsBackground = true }.Start();
            };
        }
    }
}
