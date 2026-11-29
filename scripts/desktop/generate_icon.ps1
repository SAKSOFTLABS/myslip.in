Add-Type -AssemblyName System.Drawing

$icoPath = "$PSScriptRoot\myslip.ico"

# Draw 256x256 high-resolution app icon
$bmp = New-Object System.Drawing.Bitmap 256, 256
$g = [System.Drawing.Graphics]::FromImage($bmp)
$g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
$g.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::AntiAliasGridFit

# 1. Dark Rounded Card Background
$rect = New-Object System.Drawing.Rectangle 8, 8, 240, 240
$brush = New-Object System.Drawing.Drawing2D.LinearGradientBrush $rect, ([System.Drawing.Color]::FromArgb(15, 23, 42)), ([System.Drawing.Color]::FromArgb(30, 58, 138)), 45.0
$path = New-Object System.Drawing.Drawing2D.GraphicsPath
$radius = 48
$d = $radius * 2
$path.AddArc(8, 8, $d, $d, 180, 90)
$path.AddArc(248 - $d, 8, $d, $d, 270, 90)
$path.AddArc(248 - $d, 248 - $d, $d, $d, 0, 90)
$path.AddArc(8, 248 - $d, $d, $d, 90, 90)
$path.CloseFigure()
$g.FillPath($brush, $path)

# Subtle Cyan Glow Border
$pen = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(90, 56, 189, 248)), 3
$g.DrawPath($pen, $path)

# 2. Receipt Shape
$receiptBrush = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::White)
$rPath = New-Object System.Drawing.Drawing2D.GraphicsPath
$rPath.AddArc(56, 40, 24, 24, 180, 90)
$rPath.AddArc(176, 40, 24, 24, 270, 90)
$rPath.AddLine(200, 52, 200, 186)
# Jagged bottom
$rPath.AddLine(200, 186, 182, 194)
$rPath.AddLine(182, 194, 164, 186)
$rPath.AddLine(164, 186, 146, 194)
$rPath.AddLine(146, 194, 128, 186)
$rPath.AddLine(128, 186, 110, 194)
$rPath.AddLine(110, 194, 92, 186)
$rPath.AddLine(92, 186, 74, 194)
$rPath.AddLine(74, 194, 56, 186)
$rPath.CloseFigure()
$g.FillPath($receiptBrush, $rPath)

# Receipt internal lines
$bluePen = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(30, 58, 138)), 7
$grayPen = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(203, 213, 225)), 5
$greenPen = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(16, 185, 129)), 6

$g.DrawLine($bluePen, 78, 68, 178, 68)
$g.DrawLine($grayPen, 78, 90, 150, 90)
$g.DrawLine($grayPen, 78, 110, 178, 110)
$g.DrawLine($grayPen, 78, 130, 130, 130)
$g.DrawLine($greenPen, 78, 154, 178, 154)

# 3. Label "MYSLIP"
$font = [System.Drawing.Font]::new("Segoe UI", [single]15, [System.Drawing.FontStyle]::Bold)
$textBrush = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(56, 189, 248))
$stringFormat = New-Object System.Drawing.StringFormat
$stringFormat.Alignment = [System.Drawing.StringAlignment]::Center
$g.DrawString("MYSLIP", $font, $textBrush, [single]128, [single]202, $stringFormat)

# Convert to valid ICO
$iconHandle = $bmp.GetHicon()
$icon = [System.Drawing.Icon]::FromHandle($iconHandle)
$fileStream = New-Object System.IO.FileStream $icoPath, ([System.IO.FileMode]::Create)
$icon.Save($fileStream)
$fileStream.Close()
$g.Dispose()
$bmp.Dispose()

Write-Host "SUCCESS: Icon created at $icoPath"
