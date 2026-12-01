$errorActionPreference = 'Stop'

$pptxPath = Join-Path $PSScriptRoot 'College_Equipment_Inventory_Presentation.pptx'

$ppt = New-Object -ComObject PowerPoint.Application
$ppt.Visible = -1
$presentation = $ppt.Presentations.Add(-1)
$presentation.PageSetup.SlideWidth = 13.333 * 72
$presentation.PageSetup.SlideHeight = 7.5 * 72

$colorNavy = 30
$colorBlue = 0x0D6EFD
$colorWhite = 0xFFFFFF
$colorLight = 0xF4F7FB
$colorText = 0x1E293B
$colorMuted = 0x64748B
$colorGreen = 0x198754
$colorGold = 0xFFC107
$colorRed = 0xDC3545

function Add-TextBox {
    param(
        [object]$Slide,
        [string]$Text,
        [double]$Left,
        [double]$Top,
        [double]$Width,
        [double]$Height,
        [int]$FontSize = 24,
        [int]$FontColor = $colorText,
        [int]$FontWeight = 400,
        [string]$Alignment = 'Left'
    )

    $box = $Slide.Shapes.AddTextbox(1, $Left * 72, $Top * 72, $Width * 72, $Height * 72)
    $box.TextFrame.TextRange.Text = $Text
    $box.TextFrame.TextRange.Font.Name = 'Aptos'
    $box.TextFrame.TextRange.Font.Size = $FontSize
    $box.TextFrame.TextRange.Font.Color.RGB = $FontColor
    $box.TextFrame.TextRange.Font.Bold = $FontWeight
    $box.TextFrame.TextRange.ParagraphFormat.Alignment =
        if ($Alignment -eq 'Center') { 2 } elseif ($Alignment -eq 'Right') { 3 } else { 1 }
    $box.TextFrame.MarginLeft = 4
    $box.TextFrame.MarginRight = 4
    $box.TextFrame.MarginTop = 4
    $box.TextFrame.MarginBottom = 4
    return $box
}

function Add-Header {
    param([object]$Slide, [string]$Title, [int]$SlideNumber)

    $bg = $Slide.Shapes.AddShape(1, 0, 0, $presentation.PageSetup.SlideWidth, $presentation.PageSetup.SlideHeight)
    $bg.Fill.ForeColor.RGB = $colorLight
    $bg.Line.Visible = 0
    $bg.ZOrder(0)

    $bar = $Slide.Shapes.AddShape(1, 0, 0, $presentation.PageSetup.SlideWidth, 0.16 * 72)
    $bar.Fill.ForeColor.RGB = $colorBlue
    $bar.Line.Visible = 0

    Add-TextBox -Slide $Slide -Text $Title -Left 0.65 -Top 0.42 -Width 12 -Height 0.62 -FontSize 26 -FontWeight -1

    $footer = $Slide.Shapes.AddTextbox(1, 0.65 * 72, 7.08 * 72, 11.8 * 72, 0.22 * 72)
    $footer.TextFrame.TextRange.Text = 'College Equipment Inventory Management System  |  ' + $SlideNumber
    $footer.TextFrame.TextRange.Font.Name = 'Aptos'
    $footer.TextFrame.TextRange.Font.Size = 9
    $footer.TextFrame.TextRange.Font.Color.RGB = $colorMuted
}

function Add-BulletSlide {
    param([object]$Slide, [string]$Title, [string[]]$Bullets, [int]$Number)
    Add-Header -Slide $Slide -Title $Title -SlideNumber $Number

    $y = 1.28
    foreach ($bullet in $Bullets) {
        $dot = $Slide.Shapes.AddShape(9, 0.78 * 72, ($y + 0.11) * 72, 0.11 * 72, 0.11 * 72)
        $dot.Fill.ForeColor.RGB = $colorBlue
        $dot.Line.Visible = 0
        Add-TextBox -Slide $Slide -Text $bullet -Left 1.02 -Top $y -Width 11.45 -Height 0.74 -FontSize 21
        $y += 0.93
    }
}

function Add-Card {
    param([object]$Slide, [double]$Left, [double]$Top, [double]$Width, [double]$Height, [string]$Heading, [string]$Body, [int]$Accent = $colorBlue)

    $card = $Slide.Shapes.AddShape(5, $Left * 72, $Top * 72, $Width * 72, $Height * 72)
    $card.Fill.ForeColor.RGB = $colorWhite
    $card.Line.ForeColor.RGB = 0xDEE5EF
    $card.Line.Weight = 1

    $accentShape = $Slide.Shapes.AddShape(1, $Left * 72, $Top * 72, 0.08 * 72, $Height * 72)
    $accentShape.Fill.ForeColor.RGB = $Accent
    $accentShape.Line.Visible = 0

    Add-TextBox -Slide $Slide -Text $Heading -Left ($Left + 0.20) -Top ($Top + 0.18) -Width ($Width - 0.4) -Height 0.42 -FontSize 17 -FontWeight -1
    Add-TextBox -Slide $Slide -Text $Body -Left ($Left + 0.20) -Top ($Top + 0.68) -Width ($Width - 0.4) -Height ($Height - 0.86) -FontSize 15 -FontColor $colorMuted
}

$slides = @(
    @{
        Title = 'Title'
        Add = {
            $slide = $presentation.Slides.Add($presentation.Slides.Count + 1, 12)
            $bg = $slide.Shapes.AddShape(1, 0, 0, $presentation.PageSetup.SlideWidth, $presentation.PageSetup.SlideHeight)
            $bg.Fill.ForeColor.RGB = $colorNavy
            $bg.Line.Visible = 0
            $accent = $slide.Shapes.AddShape(1, 0, 0, 0.18 * 72, $presentation.PageSetup.SlideHeight)
            $accent.Fill.ForeColor.RGB = $colorBlue
            $accent.Line.Visible = 0
            Add-TextBox -Slide $slide -Text 'COLLEGE EQUIPMENT INVENTORY' -Left 0.85 -Top 1.55 -Width 11.3 -Height 0.55 -FontSize 17 -FontWeight -1 -FontColor 0x93C5FD
            Add-TextBox -Slide $slide -Text 'College Equipment Inventory' -Left 0.85 -Top 2.18 -Width 11.3 -Height 0.86 -FontSize 36 -FontWeight -1 -FontColor $colorWhite
            Add-TextBox -Slide $slide -Text 'Management System Using PHP, MySQL,' -Left 0.85 -Top 3.05 -Width 11.3 -Height 0.58 -FontSize 25 -FontWeight -1 -FontColor $colorWhite
            Add-TextBox -Slide $slide -Text 'and QR Code API Integration' -Left 0.85 -Top 3.62 -Width 11.3 -Height 0.58 -FontSize 25 -FontWeight -1 -FontColor $colorWhite
            Add-TextBox -Slide $slide -Text 'Presenter: ____________________' -Left 0.85 -Top 5.35 -Width 5.2 -Height 0.4 -FontSize 16 -FontColor $colorWhite
            Add-TextBox -Slide $slide -Text 'College / Course / Date' -Left 0.85 -Top 5.78 -Width 5.2 -Height 0.4 -FontSize 16 -FontColor 0xCBD5E1
        }
    },
    @{ Title='Introduction'; Bullets=@('A web-based inventory system for college equipment','Uses PHP, MySQL, and a responsive Bootstrap interface','Centralizes records instead of paper lists or scattered spreadsheets','Supports administrator-controlled management and reporting') },
    @{ Title='Background of the Project'; Bullets=@('Colleges manage laptops, projectors, laboratory tools, networking devices, and audio equipment','Each item has an asset tag, category, location, serial number, and condition','Manual records are slower to update and easier to lose or duplicate','A digital system provides one searchable record of the inventory') },
    @{ Title='Statement of the Problem'; Bullets=@('Equipment details may be missing or outdated','Finding an item, its location, or its condition takes too much time','Maintenance needs may not be identified quickly','A centralized database is needed for accurate inventory records') },
    @{ Title='Project Objectives'; Bullets=@('Provide secure administrator login','Implement equipment and category CRUD operations','Track equipment location and condition','Support search, QR lookup, reports, profile management, and printing') },
    @{ Title='Project Description and Purpose'; Bullets=@('PHP processes application requests','PDO securely connects PHP to MySQL','QRServer creates equipment QR labels','html5-qrcode provides browser camera scanning','Purpose: maintain accurate and accessible equipment records') },
    @{ Title='Target Users and Scope'; Bullets=@('Primary users: college administrators and equipment managers','Included: login, dashboard, CRUD, search, categories, QR, reports, and profile','Excluded: loans, purchasing, notifications, approvals, multiple roles, and advanced analytics','Scope is practical for a college IT final project') },
    @{ Title='Technologies Used'; Bullets=@('PHP with XAMPP','MySQL/MariaDB and PDO','HTML, CSS, JavaScript, and Bootstrap 5','QRServer API and html5-qrcode','Chart.js for report visual summaries') },
    @{ Title='Main System Features'; Bullets=@('Dashboard totals and recent records','Equipment add, view, edit, delete, search, and filters','Category management','QR generation, manual lookup, and camera scanning','Reports, printing, and administrator profile management') },
    @{ Title='Database Overview'; Bullets=@('Database: college_equipment_inventory','admins: account details and password hash','categories: category name and description','equipment_records: asset tag, category, location, condition, and notes','equipment_records.category_id is linked to categories.id') },
    @{ Title='QR Code Integration'; Bullets=@('Each equipment record has a unique asset tag','Example asset tag: CEI-2026-001','QRServer generates a PNG QR label','The QR code contains only the asset tag','Manual lookup or camera scanning retrieves the matching MySQL record') },
    @{ Title='Security and Data Protection'; Bullets=@('Session-based administrator authentication','Passwords stored with password_hash()','Login verification with password_verify()','CSRF tokens on POST forms','PDO prepared statements and server-side validation') },
    @{ Title='System Testing and Results'; Bullets=@('PHP syntax validation passed','Unauthorized-access and CSRF tests passed','Equipment CRUD, search, categories, reports, and profile tests passed','QRServer and manual tag lookup passed','Physical camera decoding requires a real webcam for final confirmation') },
    @{ Title='Live System Demonstration'; Bullets=@('Open http://localhost/equipment_inventory/','Log in and show the dashboard','Add, view, edit, search, and filter equipment','Generate and scan a QR code','Manage categories, reports, profile, and logout') },
    @{ Title='Conclusion and Recommendations'; Bullets=@('The system provides a practical central inventory solution','Core CRUD, reporting, and QR features are implemented','Recommendation: change the sample password immediately','Recommendation: use HTTPS, protected database credentials, and backups','Future improvements: roles, borrowing, and public hosting') }
)

$slideNumber = 1

foreach ($item in $slides) {
    if ($item.Title -eq 'Title') {
        & $item.Add
    } else {
        $slide = $presentation.Slides.Add($presentation.Slides.Count + 1, 12)
        Add-BulletSlide -Slide $slide -Title $item.Title -Bullets $item.Bullets -Number $slideNumber
    }
    $slideNumber++
}

$presentation.SaveAs($pptxPath)
$presentation.Close()
$ppt.Quit()

Write-Output "Created: $pptxPath"
