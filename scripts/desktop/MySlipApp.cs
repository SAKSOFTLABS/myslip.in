using System;
using System.Diagnostics;
using System.IO;
using System.Windows.Forms;

namespace MySlipApp
{
    static class Program
    {
        private const string TargetUrl = "https://myslip.in/login";
        private const string AppTitle = "MYSLIP - Billing & Accounting";

        [STAThread]
        static void Main()
        {
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);

            string browserPath = FindBrowserExecutable();

            if (!string.IsNullOrEmpty(browserPath))
            {
                string appData = Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData);
                string userProfileDir = Path.Combine(appData, "MySlipApp", "Data");

                ProcessStartInfo psi = new ProcessStartInfo();
                psi.FileName = browserPath;
                psi.Arguments = string.Format(
                    "--app=\"{0}\" --user-data-dir=\"{1}\" --start-maximized --no-first-run --no-default-browser-check --disable-sync",
                    TargetUrl,
                    userProfileDir
                );
                psi.UseShellExecute = false;

                try
                {
                    Process.Start(psi);
                    return;
                }
                catch
                {
                    // Fallback to default browser
                }
            }

            try
            {
                Process.Start(new ProcessStartInfo(TargetUrl) { UseShellExecute = true });
            }
            catch (Exception ex)
            {
                MessageBox.Show("Unable to open MYSLIP: " + ex.Message, AppTitle, MessageBoxButtons.OK, MessageBoxIcon.Error);
            }
        }

        static string FindBrowserExecutable()
        {
            string[] edgeCandidates = new string[]
            {
                Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFilesX86), @"Microsoft\Edge\Application\msedge.exe"),
                Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles), @"Microsoft\Edge\Application\msedge.exe"),
                Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), @"Microsoft\Edge\Application\msedge.exe")
            };

            foreach (string p in edgeCandidates)
            {
                if (File.Exists(p)) return p;
            }

            string[] chromeCandidates = new string[]
            {
                Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles), @"Google\Chrome\Application\chrome.exe"),
                Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFilesX86), @"Google\Chrome\Application\chrome.exe"),
                Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), @"Google\Chrome\Application\chrome.exe")
            };

            foreach (string p in chromeCandidates)
            {
                if (File.Exists(p)) return p;
            }

            string bravePath = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles), @"BraveSoftware\Brave-Browser\Application\brave.exe");
            if (File.Exists(bravePath)) return bravePath;

            return null;
        }
    }
}
