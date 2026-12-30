using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.IO.Compression;
using System.Linq;
using System.Reflection;
using System.Security.Cryptography;
using System.Text;
using System.Threading;

[assembly: AssemblyTitle("OtoCloud")]
[assembly: AssemblyProduct("OtoCloud")]
[assembly: AssemblyCompany("OtoCloud")]

namespace OtoCloud
{
    /// <summary>
    /// Where OtoCloud lives on a clinic's laptop:
    ///   OtoCloud.exe     the tray program (Tray.cs)
    ///   current.txt      the version in use
    ///   v\(version)\     app (the website's code), php
    ///   data\            the clinic's database, pictures and settings. Updates never replace it.
    ///   helper.json      tells the OtoCloud Helper where to send tests without internet
    /// </summary>
    sealed class Installation
    {
        public readonly string Root;

        public Installation(string root) { Root = root; }

        public static string DefaultRoot
        {
            get { return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "OtoCloud Clinic"); }
        }

        public string Data { get { return Path.Combine(Root, "data"); } }
        public string Storage { get { return Path.Combine(Data, "storage"); } }
        public string Database { get { return Path.Combine(Data, "otocloud.sqlite"); } }
        public string EnvFile { get { return Path.Combine(Data, "laptop.env"); } }
        public string Program { get { return Path.Combine(Root, "OtoCloud.exe"); } }
        string CurrentFile { get { return Path.Combine(Root, "current.txt"); } }

        public string Current
        {
            get { return File.Exists(CurrentFile) ? File.ReadAllText(CurrentFile).Trim() : null; }
            set { WriteWhole(CurrentFile, value); }
        }

        /// <summary>Written beside and then swapped, so nobody ever reads half a file, even after a power cut.</summary>
        static void WriteWhole(string file, string text)
        {
            File.WriteAllText(file + ".new", text);
            if (File.Exists(file)) File.Replace(file + ".new", file, null);
            else File.Move(file + ".new", file);
        }

        public string VersionDir(string version) { return Path.Combine(Root, "v", version); }
        public string App(string version) { return Path.Combine(VersionDir(version), "app"); }
        public string Php(string version) { return Path.Combine(VersionDir(version), "php", "php.exe"); }

        public string Setting(string key)
        {
            if (!File.Exists(EnvFile)) return null;
            var line = File.ReadAllLines(EnvFile).FirstOrDefault(l => l.StartsWith(key + "="));
            return line == null ? null : line.Substring(key.Length + 1).Trim('"');
        }

        public int Port { get { int port; return int.TryParse(Setting("OTOCLOUD_PORT"), out port) ? port : 8475; } }
        public string Link { get { return "http://otocloud.localhost:" + Port; } }

        /// <summary>One name per installation, for "is it running already?" and "please quit".</summary>
        public string Name(string what)
        {
            using (var sha = SHA256.Create())
                return @"Local\OtoCloudClinic-" + what + "-" + BitConverter.ToString(sha.ComputeHash(Encoding.UTF8.GetBytes(Root.ToLowerInvariant())), 0, 6);
        }

        public void Log(string text)
        {
            try
            {
                var file = Path.Combine(Data, "program.log");
                if (File.Exists(file) && new FileInfo(file).Length > 500000) File.Delete(file);
                File.AppendAllText(file, DateTime.Now.ToString("yyyy-MM-dd HH:mm:ss ") + text + Environment.NewLine);
            }
            catch (IOException) { }
        }

        /// <summary>The settings of this laptop, made once. The key stays the same for ever.</summary>
        public void WriteSettings(int port)
        {
            Directory.CreateDirectory(Data);
            foreach (var dir in new[] { @"app\private", @"framework\cache\data", @"framework\sessions", @"framework\opcache", @"framework\views", "logs" })
                Directory.CreateDirectory(Path.Combine(Storage, dir));
            if (!File.Exists(EnvFile))
            {
                var key = new byte[32];
                using (var random = RandomNumberGenerator.Create()) random.GetBytes(key);
                var database = Database.Replace('\\', '/');
                File.WriteAllLines(EnvFile, new[]
                {
                    "APP_NAME=OtoCloud", "APP_ENV=production", "APP_DEBUG=false", "APP_KEY=base64:" + Convert.ToBase64String(key),
                    "APP_URL=http://otocloud.localhost:" + port, "OTOCLOUD_LAPTOP=true", "OTOCLOUD_PORT=" + port,
                    "DB_CONNECTION=sqlite", "DB_DATABASE=\"" + database + "\"", "DB_JOURNAL_MODE=wal", "DB_BUSY_TIMEOUT=10000", "DB_SYNCHRONOUS=full",
                    "SESSION_DRIVER=file", "SESSION_LIFETIME=720", "SESSION_EXPIRE_ON_CLOSE=true", "SESSION_COOKIE=otocloud_laptop",
                    "CACHE_STORE=file", "QUEUE_CONNECTION=sync", "BROADCAST_CONNECTION=log", "FILESYSTEM_DISK=local", "MAIL_MAILER=array",
                    "LOG_CHANNEL=daily", "LOG_DAILY_DAYS=14", "LOG_LEVEL=warning", "BCRYPT_ROUNDS=12",
                });
            }
            if (!File.Exists(Database)) File.WriteAllBytes(Database, new byte[0]);
            WriteWhole(Path.Combine(Root, "helper.json"), "{\"address\":\"http://127.0.0.1:" + port + "/api/helper\"}");
        }

        public static void Unpack(Stream package, string target, Action<int> progress)
        {
            var root = Path.GetFullPath(target) + Path.DirectorySeparatorChar;
            using (var zip = new ZipArchive(package, ZipArchiveMode.Read))
            {
                int done = 0, last = -1;
                foreach (var entry in zip.Entries)
                {
                    var file = Path.GetFullPath(Path.Combine(target, entry.FullName));
                    if (!file.StartsWith(root, StringComparison.OrdinalIgnoreCase)) throw new InvalidDataException("Unexpected file name in the package.");
                    if (entry.FullName.EndsWith("/")) Directory.CreateDirectory(file);
                    else
                    {
                        Directory.CreateDirectory(Path.GetDirectoryName(file));
                        entry.ExtractToFile(file, true);
                    }
                    var percent = ++done * 100 / zip.Entries.Count;
                    if (progress != null && percent != last) progress(last = percent);
                }
            }
        }

        /// <summary>Unpacks a version and makes it ready, without touching the version in use.</summary>
        public void AddVersion(Stream package, string version, Action<int> progress)
        {
            var dir = VersionDir(version);
            Remove(dir);
            Unpack(package, dir, progress);
            foreach (var file in new[] { "app\\artisan", "php\\php.exe", "OtoCloud.exe" })
                if (!File.Exists(Path.Combine(dir, file))) throw new InvalidDataException("The package is not complete: " + file);
            Prepare(version);
        }

        /// <summary>Settings and database for a version. The database is put back if that fails.</summary>
        void Prepare(string version)
        {
            var env = File.ReadAllLines(EnvFile).Where(l => !l.StartsWith("OTOCLOUD_VERSION=")).ToList();
            env.Add("OTOCLOUD_VERSION=" + version);
            File.WriteAllLines(Path.Combine(App(version), ".env"), env);

            var before = Database + ".before-update";
            Artisan(version, "db:show --quiet", true); // takes over what an earlier run left in the journal
            CopyDatabase(Database, before);
            try
            {
                Artisan(version, "migrate --force --no-interaction", false);
                Artisan(version, "config:cache", false);
                Artisan(version, "view:cache", false);
            }
            catch
            {
                CopyDatabase(before, Database);
                throw;
            }
            finally
            {
                foreach (var end in new[] { "", "-wal", "-shm" }) if (File.Exists(before + end)) File.Delete(before + end);
            }
        }

        static void CopyDatabase(string from, string to)
        {
            foreach (var end in new[] { "", "-wal" })
            {
                if (File.Exists(from + end)) File.Copy(from + end, to + end, true);
                else if (File.Exists(to + end)) File.Delete(to + end);
            }
            if (File.Exists(to + "-shm")) File.Delete(to + "-shm");
        }

        public void Artisan(string version, string command, bool mayFail)
        {
            var process = Start(version, "artisan " + command, true);
            var output = process.StandardOutput.ReadToEndAsync();
            var errors = process.StandardError.ReadToEndAsync();
            if (!process.WaitForExit(300000)) { process.Kill(); throw new Exception("OtoCloud took too long: " + command); }
            if (process.ExitCode != 0)
            {
                Log(command + " failed: " + output.Result + errors.Result);
                if (!mayFail) throw new Exception("Preparing OtoCloud failed at: " + command);
            }
        }

        /// <summary>Starts this version's own PHP, with nothing of other PHP installations on the computer.</summary>
        public Process Start(string version, string arguments, bool readOutput)
        {
            var info = new ProcessStartInfo(Php(version), arguments)
            {
                WorkingDirectory = App(version), UseShellExecute = false, CreateNoWindow = true,
                RedirectStandardOutput = readOutput, RedirectStandardError = readOutput,
            };
            info.EnvironmentVariables["PHPRC"] = Path.GetDirectoryName(Php(version));
            info.EnvironmentVariables["PHP_INI_SCAN_DIR"] = "";
            info.EnvironmentVariables["LARAVEL_STORAGE_PATH"] = Storage;
            return Process.Start(info);
        }

        /// <summary>Takes the versions away that are not used any more. What is still open goes next time.</summary>
        public void RemoveOldVersions()
        {
            var parent = Path.Combine(Root, "v");
            if (!Directory.Exists(parent)) return;
            foreach (var dir in Directory.GetDirectories(parent))
                if (!string.Equals(Path.GetFileName(dir), Current, StringComparison.OrdinalIgnoreCase))
                    try { Directory.Delete(dir, true); } catch (Exception e) { Log("Old version stays for now: " + e.Message); }
        }

        static void Remove(string dir)
        {
            for (var i = 0; Directory.Exists(dir); i++)
                try { Directory.Delete(dir, true); }
                catch (Exception) { if (i > 10) throw; Thread.Sleep(500); }
        }

        /// <summary>Asks a running OtoCloud of this installation to stop. False: it did not.</summary>
        public bool Quit()
        {
            EventWaitHandle quit;
            if (!EventWaitHandle.TryOpenExisting(Name("quit"), out quit)) return true;
            using (quit) quit.Set();
            for (var i = 0; i < 60; i++)
            {
                Mutex running;
                if (!Mutex.TryOpenExisting(Name("running"), out running)) return true;
                running.Dispose();
                Thread.Sleep(500);
            }
            return false;
        }
    }
}
