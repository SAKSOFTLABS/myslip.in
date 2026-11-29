$ErrorActionPreference = "Stop"
$ProgressPreference = "SilentlyContinue"
$csc = "C:\Windows\Microsoft.NET\Framework64\v4.0.30319\csc.exe"
$scratch = $PSScriptRoot
$icoPath = "$scratch\myslip.ico"
$repoRoot = (Resolve-Path "$PSScriptRoot\..\..").Path
$downloadDir = "$repoRoot\public\downloads"

if (!(Test-Path $downloadDir)) {
    New-Item -ItemType Directory -Path $downloadDir -Force | Out-Null
}

Write-Host "1. Compiling App Runner (MySlipApp.cs)..."
$appExe = "$scratch\app_runner.exe"
$compileArgsApp = @(
    "/target:winexe",
    "/optimize+",
    "/platform:anycpu",
    "/win32icon:$icoPath",
    "/out:$appExe",
    "/reference:System.dll",
    "/reference:System.Windows.Forms.dll",
    "/reference:System.Drawing.dll",
    "$scratch\MySlipApp.cs"
)
& $csc $compileArgsApp
if (!(Test-Path $appExe)) { throw "Failed to compile app_runner.exe" }
Write-Host "App runner compiled: $( (Get-Item $appExe).Length ) bytes"

Write-Host "2. Compiling Uninstaller (UninstallApp.cs)..."
$uninstExe = "$scratch\uninstaller.exe"
$compileArgsUninst = @(
    "/target:winexe",
    "/optimize+",
    "/platform:anycpu",
    "/win32icon:$icoPath",
    "/out:$uninstExe",
    "/reference:System.dll",
    "/reference:System.Windows.Forms.dll",
    "/reference:System.Drawing.dll",
    "$scratch\UninstallApp.cs"
)
& $csc $compileArgsUninst
if (!(Test-Path $uninstExe)) { throw "Failed to compile uninstaller.exe" }
Write-Host "Uninstaller compiled: $( (Get-Item $uninstExe).Length ) bytes"

Write-Host "3. Encoding payloads to Base64..."
$appBase64 = [Convert]::ToBase64String([IO.File]::ReadAllBytes($appExe))
$uninstBase64 = [Convert]::ToBase64String([IO.File]::ReadAllBytes($uninstExe))
$icoBase64 = [Convert]::ToBase64String([IO.File]::ReadAllBytes($icoPath))

# Write README file
$readmeText = @"
==================================================
   MYSLIP.IN — Windows Desktop Application
==================================================

How to use:
1. Double-click "MySlip-Setup.exe" to install MYSLIP on your Windows PC.
2. You can choose any installation directory during setup.
3. Automatically creates shortcuts on your Desktop and Start Menu.
4. Run without browser tabs or address bar for a native accounting software experience.

Website: https://myslip.in
Login: https://myslip.in/login
Support: contact@myslip.in
==================================================
"@
$readmeBase64 = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($readmeText))

Write-Host "4. Generating MySlipSetup.cs source code..."
$setupCs = @"
using System;
using System.Drawing;
using System.Diagnostics;
using System.IO;
using System.Windows.Forms;
using Microsoft.Win32;

namespace MySlipInstaller
{
    public class InstallerForm : Form
    {
        private Panel pnlHeader;
        private Label lblHeaderTitle;
        private Label lblHeaderSub;
        private Panel pnlBody;
        private Label lblIntro;
        private Label lblIntro2;
        private GroupBox grpLocation;
        private TextBox txtPath;
        private Button btnBrowse;
        private Label lblSpaceInfo;
        private GroupBox grpOptions;
        private CheckBox chkDesktop;
        private CheckBox chkStartMenu;
        private ProgressBar prgBar;
        private Label lblStatus;
        private Label lblComplete;
        private CheckBox chkLaunch;
        private Panel pnlBottom;
        private Button btnInstall;
        private Button btnCancel;
        private bool isInstalled = false;

        private static readonly string AppPayloadBase64 = "$appBase64";
        private static readonly string UninstPayloadBase64 = "$uninstBase64";
        private static readonly string IcoPayloadBase64 = "$icoBase64";
        private static readonly string ReadmePayloadBase64 = "$readmeBase64";

        public InstallerForm()
        {
            InitializeComponent();
            UpdateSpaceInfo();
        }

        private void InitializeComponent()
        {
            this.Text = "MYSLIP Setup — Billing & Accounting";
            this.Size = new Size(540, 440);
            this.StartPosition = FormStartPosition.CenterScreen;
            this.FormBorderStyle = FormBorderStyle.FixedDialog;
            this.MaximizeBox = false;
            this.MinimizeBox = true;
            this.Font = new Font("Segoe UI", 9F, FontStyle.Regular);
            this.BackColor = Color.FromArgb(248, 250, 252);

            try
            {
                byte[] iconBytes = Convert.FromBase64String(IcoPayloadBase64);
                using (MemoryStream ms = new MemoryStream(iconBytes))
                {
                    this.Icon = new Icon(ms);
                }
            }
            catch { }

            // 1. Header Panel
            pnlHeader = new Panel();
            pnlHeader.Dock = DockStyle.Top;
            pnlHeader.Height = 72;
            pnlHeader.BackColor = Color.FromArgb(15, 23, 42); // Slate 900

            lblHeaderTitle = new Label();
            lblHeaderTitle.Text = "MYSLIP Setup Wizard";
            lblHeaderTitle.Font = new Font("Segoe UI", 12F, FontStyle.Bold);
            lblHeaderTitle.ForeColor = Color.White;
            lblHeaderTitle.Location = new Point(20, 14);
            lblHeaderTitle.AutoSize = true;

            lblHeaderSub = new Label();
            lblHeaderSub.Text = "Choose where to install MYSLIP on your computer";
            lblHeaderSub.Font = new Font("Segoe UI", 8.5F, FontStyle.Regular);
            lblHeaderSub.ForeColor = Color.FromArgb(148, 163, 184); // Slate 400
            lblHeaderSub.Location = new Point(20, 40);
            lblHeaderSub.AutoSize = true;

            pnlHeader.Controls.Add(lblHeaderTitle);
            pnlHeader.Controls.Add(lblHeaderSub);

            // 2. Bottom Button Panel
            pnlBottom = new Panel();
            pnlBottom.Dock = DockStyle.Bottom;
            pnlBottom.Height = 56;
            pnlBottom.BackColor = Color.FromArgb(241, 245, 249);
            pnlBottom.Paint += (s, e) => {
                e.Graphics.DrawLine(new Pen(Color.FromArgb(226, 232, 240)), 0, 0, pnlBottom.Width, 0);
            };

            btnInstall = new Button();
            btnInstall.Text = "Install";
            btnInstall.Size = new Size(95, 32);
            btnInstall.Location = new Point(320, 12);
            btnInstall.BackColor = Color.FromArgb(30, 58, 138); // Primary Navy
            btnInstall.ForeColor = Color.White;
            btnInstall.FlatStyle = FlatStyle.Flat;
            btnInstall.FlatAppearance.BorderSize = 0;
            btnInstall.Font = new Font("Segoe UI", 9F, FontStyle.Bold);
            btnInstall.Cursor = Cursors.Hand;
            btnInstall.Click += BtnInstall_Click;

            btnCancel = new Button();
            btnCancel.Text = "Cancel";
            btnCancel.Size = new Size(85, 32);
            btnCancel.Location = new Point(425, 12);
            btnCancel.BackColor = Color.White;
            btnCancel.ForeColor = Color.FromArgb(71, 85, 105);
            btnCancel.FlatStyle = FlatStyle.Flat;
            btnCancel.FlatAppearance.BorderColor = Color.FromArgb(203, 213, 225);
            btnCancel.Cursor = Cursors.Hand;
            btnCancel.Click += (s, e) => this.Close();

            pnlBottom.Controls.Add(btnInstall);
            pnlBottom.Controls.Add(btnCancel);

            // 3. Body Panel
            pnlBody = new Panel();
            pnlBody.Dock = DockStyle.Fill;
            pnlBody.Padding = new Padding(20, 15, 20, 10);

            lblIntro = new Label();
            lblIntro.Text = "Setup will install MYSLIP Billing & Accounting in the following folder.";
            lblIntro.Location = new Point(20, 12);
            lblIntro.AutoSize = true;
            lblIntro.ForeColor = Color.FromArgb(30, 41, 59);

            lblIntro2 = new Label();
            lblIntro2.Text = "To install in a different folder, click Browse and choose another location.";
            lblIntro2.Location = new Point(20, 32);
            lblIntro2.AutoSize = true;
            lblIntro2.ForeColor = Color.FromArgb(100, 116, 139);

            // GroupBox Location
            grpLocation = new GroupBox();
            grpLocation.Text = "Destination Folder";
            grpLocation.Location = new Point(20, 60);
            grpLocation.Size = new Size(485, 80);
            grpLocation.ForeColor = Color.FromArgb(51, 65, 85);

            string defaultPath = Path.Combine(
                Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
                "Programs",
                "MYSLIP"
            );

            txtPath = new TextBox();
            txtPath.Text = defaultPath;
            txtPath.Location = new Point(15, 30);
            txtPath.Size = new Size(365, 25);
            txtPath.TextChanged += (s, e) => UpdateSpaceInfo();

            btnBrowse = new Button();
            btnBrowse.Text = "Browse...";
            btnBrowse.Location = new Point(390, 28);
            btnBrowse.Size = new Size(80, 27);
            btnBrowse.BackColor = Color.White;
            btnBrowse.ForeColor = Color.FromArgb(30, 41, 59);
            btnBrowse.FlatStyle = FlatStyle.Flat;
            btnBrowse.FlatAppearance.BorderColor = Color.FromArgb(203, 213, 225);
            btnBrowse.Cursor = Cursors.Hand;
            btnBrowse.Click += BtnBrowse_Click;

            grpLocation.Controls.Add(txtPath);
            grpLocation.Controls.Add(btnBrowse);

            lblSpaceInfo = new Label();
            lblSpaceInfo.Location = new Point(22, 145);
            lblSpaceInfo.AutoSize = true;
            lblSpaceInfo.ForeColor = Color.FromArgb(100, 116, 139);
            lblSpaceInfo.Font = new Font("Segoe UI", 8.25F);

            // GroupBox Options
            grpOptions = new GroupBox();
            grpOptions.Text = "Shortcut Options";
            grpOptions.Location = new Point(20, 170);
            grpOptions.Size = new Size(485, 75);
            grpOptions.ForeColor = Color.FromArgb(51, 65, 85);

            chkDesktop = new CheckBox();
            chkDesktop.Text = "Create a Desktop shortcut (MYSLIP Billing)";
            chkDesktop.Checked = true;
            chkDesktop.Location = new Point(15, 24);
            chkDesktop.AutoSize = true;

            chkStartMenu = new CheckBox();
            chkStartMenu.Text = "Create a Start Menu shortcut";
            chkStartMenu.Checked = true;
            chkStartMenu.Location = new Point(15, 48);
            chkStartMenu.AutoSize = true;

            grpOptions.Controls.Add(chkDesktop);
            grpOptions.Controls.Add(chkStartMenu);

            // Progress / Status / Finish (Hidden initially)
            prgBar = new ProgressBar();
            prgBar.Location = new Point(20, 180);
            prgBar.Size = new Size(485, 22);
            prgBar.Visible = false;

            lblStatus = new Label();
            lblStatus.Location = new Point(20, 208);
            lblStatus.Size = new Size(485, 20);
            lblStatus.ForeColor = Color.FromArgb(30, 58, 138);
            lblStatus.Visible = false;

            lblComplete = new Label();
            lblComplete.Text = "Installation Complete! MYSLIP is ready to use.";
            lblComplete.Font = new Font("Segoe UI", 10.5F, FontStyle.Bold);
            lblComplete.ForeColor = Color.FromArgb(5, 150, 105); // Green 600
            lblComplete.Location = new Point(20, 175);
            lblComplete.AutoSize = true;
            lblComplete.Visible = false;

            chkLaunch = new CheckBox();
            chkLaunch.Text = "Launch MYSLIP now";
            chkLaunch.Checked = true;
            chkLaunch.Font = new Font("Segoe UI", 9.5F, FontStyle.Bold);
            chkLaunch.ForeColor = Color.FromArgb(15, 23, 42);
            chkLaunch.Location = new Point(22, 210);
            chkLaunch.AutoSize = true;
            chkLaunch.Visible = false;

            pnlBody.Controls.Add(lblIntro);
            pnlBody.Controls.Add(lblIntro2);
            pnlBody.Controls.Add(grpLocation);
            pnlBody.Controls.Add(lblSpaceInfo);
            pnlBody.Controls.Add(grpOptions);
            pnlBody.Controls.Add(prgBar);
            pnlBody.Controls.Add(lblStatus);
            pnlBody.Controls.Add(lblComplete);
            pnlBody.Controls.Add(chkLaunch);

            this.Controls.Add(pnlBody);
            this.Controls.Add(pnlBottom);
            this.Controls.Add(pnlHeader);
        }

        private void UpdateSpaceInfo()
        {
            try
            {
                string path = txtPath.Text.Trim();
                if (string.IsNullOrEmpty(path)) return;

                string root = Path.GetPathRoot(path);
                if (!string.IsNullOrEmpty(root) && Directory.Exists(root))
                {
                    DriveInfo di = new DriveInfo(root);
                    double freeGb = (double)di.AvailableFreeSpace / (1024 * 1024 * 1024);
                    lblSpaceInfo.Text = string.Format("Space required: ~10 MB   |   Space available on drive {0} {1:F1} GB", root, freeGb);
                    return;
                }
            }
            catch { }
            lblSpaceInfo.Text = "Space required: ~10 MB";
        }

        private void BtnBrowse_Click(object sender, EventArgs e)
        {
            using (FolderBrowserDialog fbd = new FolderBrowserDialog())
            {
                fbd.Description = "Select the folder where you want to install MYSLIP:";
                fbd.ShowNewFolderButton = true;
                if (!string.IsNullOrEmpty(txtPath.Text) && Directory.Exists(txtPath.Text))
                {
                    fbd.SelectedPath = txtPath.Text;
                }
                if (fbd.ShowDialog() == DialogResult.OK)
                {
                    txtPath.Text = fbd.SelectedPath;
                    UpdateSpaceInfo();
                }
            }
        }

        private void BtnInstall_Click(object sender, EventArgs e)
        {
            if (isInstalled)
            {
                // Finish clicked
                if (chkLaunch.Checked)
                {
                    string targetExe = Path.Combine(txtPath.Text.Trim(), "MySlip.exe");
                    if (File.Exists(targetExe))
                    {
                        Process.Start(new ProcessStartInfo(targetExe) { UseShellExecute = true });
                    }
                }
                this.Close();
                return;
            }

            string targetDir = txtPath.Text.Trim();
            if (string.IsNullOrEmpty(targetDir))
            {
                MessageBox.Show("Please choose a valid destination folder.", "Invalid Folder", MessageBoxButtons.OK, MessageBoxIcon.Warning);
                return;
            }

            try
            {
                // Switch UI to installing state
                grpLocation.Enabled = false;
                grpOptions.Visible = false;
                prgBar.Visible = true;
                lblStatus.Visible = true;
                btnInstall.Enabled = false;
                btnCancel.Enabled = false;

                Application.DoEvents();

                // 1. Create Target Directory
                lblStatus.Text = "Creating installation directory...";
                prgBar.Value = 20;
                Application.DoEvents();
                if (!Directory.Exists(targetDir))
                {
                    Directory.CreateDirectory(targetDir);
                }

                // 2. Extract Application Executable
                lblStatus.Text = "Extracting MYSLIP application files...";
                prgBar.Value = 45;
                Application.DoEvents();
                string targetExe = Path.Combine(targetDir, "MySlip.exe");
                byte[] appBytes = Convert.FromBase64String(AppPayloadBase64);
                File.WriteAllBytes(targetExe, appBytes);

                // 3. Extract Uninstaller & Icon & Readme
                lblStatus.Text = "Setting up uninstaller and icons...";
                prgBar.Value = 65;
                Application.DoEvents();
                string uninstExe = Path.Combine(targetDir, "Uninstall.exe");
                byte[] uninstBytes = Convert.FromBase64String(UninstPayloadBase64);
                File.WriteAllBytes(uninstExe, uninstBytes);

                string icoFile = Path.Combine(targetDir, "myslip.ico");
                byte[] icoBytes = Convert.FromBase64String(IcoPayloadBase64);
                File.WriteAllBytes(icoFile, icoBytes);

                string readmeFile = Path.Combine(targetDir, "README-INSTALL.txt");
                byte[] readmeBytes = Convert.FromBase64String(ReadmePayloadBase64);
                File.WriteAllBytes(readmeFile, readmeBytes);

                // 4. Create Shortcuts
                lblStatus.Text = "Creating shortcuts...";
                prgBar.Value = 85;
                Application.DoEvents();

                if (chkDesktop.Checked)
                {
                    string desktop = Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory);
                    string lnkDesktop = Path.Combine(desktop, "MYSLIP Billing.lnk");
                    CreateShortcut(lnkDesktop, targetExe, targetDir, icoFile);
                }

                if (chkStartMenu.Checked)
                {
                    string startMenu = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Programs), "MYSLIP");
                    if (!Directory.Exists(startMenu)) Directory.CreateDirectory(startMenu);
                    string lnkStart = Path.Combine(startMenu, "MYSLIP Billing.lnk");
                    CreateShortcut(lnkStart, targetExe, targetDir, icoFile);
                    string lnkUninst = Path.Combine(startMenu, "Uninstall MYSLIP.lnk");
                    CreateShortcut(lnkUninst, uninstExe, targetDir, targetExe);
                }

                // 5. Register in Windows Registry
                lblStatus.Text = "Registering application...";
                prgBar.Value = 95;
                Application.DoEvents();
                RegisterUninstall(targetDir, targetExe, uninstExe, icoFile);

                prgBar.Value = 100;
                lblStatus.Visible = false;
                prgBar.Visible = false;

                // Show Complete View
                lblComplete.Visible = true;
                chkLaunch.Visible = true;
                lblHeaderSub.Text = "Setup has finished installing MYSLIP.";
                btnInstall.Text = "Finish";
                btnInstall.Enabled = true;
                btnCancel.Visible = false;
                isInstalled = true;
            }
            catch (Exception ex)
            {
                btnInstall.Enabled = true;
                btnCancel.Enabled = true;
                prgBar.Visible = false;
                lblStatus.Text = "Error during installation: " + ex.Message;
                lblStatus.ForeColor = Color.Red;
                MessageBox.Show("An error occurred during installation:\n" + ex.Message, "Installation Error", MessageBoxButtons.OK, MessageBoxIcon.Error);
            }
        }

        private void CreateShortcut(string shortcutPath, string targetExe, string workDir, string iconPath)
        {
            try
            {
                Type shellType = Type.GetTypeFromCLSID(new Guid("72C24DD5-D70A-438B-8A42-98424B88AFB8"));
                if (shellType != null)
                {
                    dynamic shell = Activator.CreateInstance(shellType);
                    dynamic shortcut = shell.CreateShortcut(shortcutPath);
                    shortcut.TargetPath = targetExe;
                    shortcut.WorkingDirectory = workDir;
                    shortcut.Description = "MYSLIP Billing & Accounting Software";
                    if (File.Exists(iconPath))
                    {
                        shortcut.IconLocation = iconPath + ",0";
                    }
                    else
                    {
                        shortcut.IconLocation = targetExe + ",0";
                    }
                    shortcut.Save();
                }
            }
            catch { }
        }

        private void RegisterUninstall(string targetDir, string targetExe, string uninstExe, string icoFile)
        {
            try
            {
                using (RegistryKey parent = Registry.CurrentUser.CreateSubKey(@"Software\Microsoft\Windows\CurrentVersion\Uninstall\MYSLIP"))
                {
                    if (parent != null)
                    {
                        parent.SetValue("DisplayName", "MYSLIP Billing & Accounting", RegistryValueKind.String);
                        parent.SetValue("DisplayIcon", targetExe + ",0", RegistryValueKind.String);
                        parent.SetValue("DisplayVersion", "1.0.0", RegistryValueKind.String);
                        parent.SetValue("Publisher", "MYSLIP.IN", RegistryValueKind.String);
                        parent.SetValue("InstallLocation", targetDir, RegistryValueKind.String);
                        parent.SetValue("UninstallString", "\"" + uninstExe + "\"", RegistryValueKind.String);
                        parent.SetValue("HelpLink", "https://myslip.in", RegistryValueKind.String);
                        parent.SetValue("URLInfoAbout", "https://myslip.in", RegistryValueKind.String);
                        parent.SetValue("NoModify", 1, RegistryValueKind.DWord);
                        parent.SetValue("NoRepair", 1, RegistryValueKind.DWord);
                    }
                }
            }
            catch { }
        }

        [STAThread]
        static void Main()
        {
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new InstallerForm());
        }
    }
}
"@

$setupCsPath = "$scratch\MySlipSetup.cs"
[System.IO.File]::WriteAllText($setupCsPath, $setupCs)
Write-Host "Setup C# Source saved to: $setupCsPath"

Write-Host "5. Compiling MySlip-Setup.exe installer..."
$outSetupExe = "$downloadDir\MySlip-Setup.exe"
$outMySlipExe = "$downloadDir\MySlip.exe"

$compileArgsSetup = @(
    "/target:winexe",
    "/optimize+",
    "/platform:anycpu",
    "/win32icon:$icoPath",
    "/out:$outSetupExe",
    "/reference:System.dll",
    "/reference:System.Windows.Forms.dll",
    "/reference:System.Drawing.dll",
    "/reference:Microsoft.CSharp.dll",
    $setupCsPath
)

& $csc $compileArgsSetup

if (Test-Path $outSetupExe) {
    $size = (Get-Item $outSetupExe).Length
    Write-Host "SUCCESS: MySlip-Setup.exe compiled successfully! Size: $size bytes"
} else {
    throw "Failed to compile MySlip-Setup.exe"
}

# Also copy MySlip-Setup.exe to MySlip.exe so any direct link to MySlip.exe also runs the installer wizard!
for ($i = 0; $i -lt 5; $i++) {
    try {
        Copy-Item $outSetupExe $outMySlipExe -Force
        break
    } catch {
        Start-Sleep -Milliseconds 500
    }
}
Write-Host "Updated $outMySlipExe with new setup installer."

# 6. Create ZIP package containing the setup installer and README
Write-Host "6. Packaging ZIP archive..."
$zipPath = "$downloadDir\MySlip-Windows-App.zip"
if (Test-Path $zipPath) { Remove-Item $zipPath -Force }

$readmePath = "$downloadDir\README-INSTALL.txt"
[System.IO.File]::WriteAllText($readmePath, $readmeText)

Compress-Archive -Path $outSetupExe, $readmePath -DestinationPath $zipPath -Force
Write-Host "SUCCESS: ZIP archive created at $zipPath"

# Cleanup intermediate binaries
Remove-Item $appExe, $uninstExe, $setupCsPath -Force -ErrorAction SilentlyContinue
