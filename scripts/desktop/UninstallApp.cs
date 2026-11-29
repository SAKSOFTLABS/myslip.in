using System;
using System.Diagnostics;
using System.IO;
using System.Windows.Forms;
using Microsoft.Win32;

namespace MySlipUninstall
{
    static class Program
    {
        [STAThread]
        static void Main()
        {
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);

            DialogResult dr = MessageBox.Show(
                "Are you sure you want to uninstall MYSLIP Billing & Accounting and remove all installed files and shortcuts?",
                "Uninstall MYSLIP",
                MessageBoxButtons.YesNo,
                MessageBoxIcon.Question
            );

            if (dr != DialogResult.Yes) return;

            string installDir = AppDomain.CurrentDomain.BaseDirectory.TrimEnd('\\', '/');

            try
            {
                // 1. Remove Desktop Shortcut
                string desktop = Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory);
                string lnkDesktop = Path.Combine(desktop, "MYSLIP Billing.lnk");
                if (File.Exists(lnkDesktop))
                {
                    try { File.Delete(lnkDesktop); } catch { }
                }

                // 2. Remove Start Menu Shortcut & Folder
                string startMenu = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Programs), "MYSLIP");
                if (Directory.Exists(startMenu))
                {
                    try { Directory.Delete(startMenu, true); } catch { }
                }

                // 3. Remove Registry Entry
                try
                {
                    using (RegistryKey key = Registry.CurrentUser.OpenSubKey(@"Software\Microsoft\Windows\CurrentVersion\Uninstall", true))
                    {
                        if (key != null) key.DeleteSubKeyTree("MYSLIP", false);
                    }
                }
                catch { }

                // 4. Self-delete after exit via background cmd process
                string cmd = string.Format("/c timeout /t 1 /nobreak > NUL & rmdir /s /q \"{0}\"", installDir);
                ProcessStartInfo psi = new ProcessStartInfo("cmd.exe", cmd)
                {
                    WindowStyle = ProcessWindowStyle.Hidden,
                    CreateNoWindow = true,
                    UseShellExecute = false
                };
                Process.Start(psi);

                MessageBox.Show(
                    "MYSLIP Billing & Accounting was successfully removed from your computer.",
                    "Uninstall Complete",
                    MessageBoxButtons.OK,
                    MessageBoxIcon.Information
                );
            }
            catch (Exception ex)
            {
                MessageBox.Show("Error during uninstall: " + ex.Message, "Uninstall", MessageBoxButtons.OK, MessageBoxIcon.Error);
            }
        }
    }
}
