Add-Type -AssemblyName System.Drawing

$outDir = Join-Path $PSScriptRoot "..\docs\diagrams"
if (-not (Test-Path $outDir)) {
    New-Item -ItemType Directory -Path $outDir -Force | Out-Null
}

function New-Canvas([int]$w, [int]$h) {
    $bmp = New-Object System.Drawing.Bitmap $w, $h
    $bmp.SetResolution(200, 200)
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $g.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::ClearTypeGridFit
    $g.Clear([System.Drawing.Color]::White)
    return @{ bmp = $bmp; g = $g }
}

function Draw-RoundRect($g, $pen, $brush, [float]$x, [float]$y, [float]$w, [float]$h, [float]$r) {
    $path = New-Object System.Drawing.Drawing2D.GraphicsPath
    $d = $r * 2
    $path.AddArc($x, $y, $d, $d, 180, 90)
    $path.AddArc($x + $w - $d, $y, $d, $d, 270, 90)
    $path.AddArc($x + $w - $d, $y + $h - $d, $d, $d, 0, 90)
    $path.AddArc($x, $y + $h - $d, $d, $d, 90, 90)
    $path.CloseFigure()
    if ($brush) { $g.FillPath($brush, $path) }
    if ($pen) { $g.DrawPath($pen, $path) }
    $path.Dispose()
}

function Draw-CenteredText($g, [string]$text, $font, $brush, [float]$x, [float]$y, [float]$w, [float]$h) {
    $sf = New-Object System.Drawing.StringFormat
    $sf.Alignment = [System.Drawing.StringAlignment]::Center
    $sf.LineAlignment = [System.Drawing.StringAlignment]::Center
    $rect = New-Object System.Drawing.RectangleF $x, $y, $w, $h
    $g.DrawString($text, $font, $brush, $rect, $sf)
    $sf.Dispose()
}

function Draw-Actor($g, [float]$cx, [float]$cy, [string]$label, $pen, $font, $brush) {
    $g.DrawEllipse($pen, $cx - 18, $cy - 55, 36, 36)
    $g.DrawLine($pen, $cx, $cy - 19, $cx, $cy + 22)
    $g.DrawLine($pen, $cx - 26, $cy - 4, $cx + 26, $cy - 4)
    $g.DrawLine($pen, $cx, $cy + 22, $cx - 20, $cy + 52)
    $g.DrawLine($pen, $cx, $cy + 22, $cx + 20, $cy + 52)
    Draw-CenteredText $g $label $font $brush ($cx - 120) ($cy + 56) 240 60
}

function Draw-Arrow($g, $pen, [float]$x1, [float]$y1, [float]$x2, [float]$y2, [string]$label = "", $font = $null, $textBrush = $null, [float]$labelOffsetY = -36) {
    $g.DrawLine($pen, $x1, $y1, $x2, $y2)
    $angle = [Math]::Atan2($y2 - $y1, $x2 - $x1)
    $len = 12
    $a1 = $angle + 2.65
    $a2 = $angle - 2.65
    $p1 = New-Object System.Drawing.PointF ($x2 + $len * [Math]::Cos($a1)), ($y2 + $len * [Math]::Sin($a1))
    $p2 = New-Object System.Drawing.PointF ($x2 + $len * [Math]::Cos($a2)), ($y2 + $len * [Math]::Sin($a2))
    $pEnd = New-Object System.Drawing.PointF $x2, $y2
    $arrowBrush = New-Object System.Drawing.SolidBrush $pen.Color
    $g.FillPolygon($arrowBrush, [System.Drawing.PointF[]]@($pEnd, $p1, $p2))
    $arrowBrush.Dispose()
    if ($label -ne "" -and $font -and $textBrush) {
        $mx = ($x1 + $x2) / 2
        $my = ($y1 + $y2) / 2 + $labelOffsetY
        $sz = $g.MeasureString($label, $font)
        Draw-CenteredText $g $label $font $textBrush ($mx - $sz.Width / 2 - 20) $my ($sz.Width + 40) ($sz.Height + 2)
    }
}

$fTitle  = New-Object System.Drawing.Font "Segoe UI", 12.5, ([System.Drawing.FontStyle]::Bold)
$fSub    = New-Object System.Drawing.Font "Segoe UI", 9.5, ([System.Drawing.FontStyle]::Bold)
$fBody   = New-Object System.Drawing.Font "Segoe UI", 8.0, ([System.Drawing.FontStyle]::Regular)
$fBold   = New-Object System.Drawing.Font "Segoe UI", 8.0, ([System.Drawing.FontStyle]::Bold)

$bDark   = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(15, 23, 42))
$bNavy   = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(30, 58, 138))
$bBoxBg  = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(248, 250, 252))
$bUcBg   = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(239, 246, 255))
$bUcAdm  = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(254, 243, 199))
$bUcCus  = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(236, 253, 245))

$pNavy   = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(30, 58, 138)), 2.5
$pSlate  = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(100, 116, 139)), 2
$pLine   = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(71, 85, 105)), 1.8
$pActor  = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(15, 23, 42)), 2.5

# ============================================================================
# 1. UML USE CASE DIAGRAM
# ============================================================================
$c1 = New-Canvas 1800 1080
$g = $c1.g

Draw-CenteredText $g "Use Case Diagram — CargoTrace (Global Shipment Visibility & Tracking Platform)" $fTitle $bDark 30 14 1740 42

Draw-RoundRect $g $pNavy $bBoxBg 360 72 1080 970 16
Draw-CenteredText $g "Sistem CargoTrace (Web Laravel & REST API)" $fSub $bNavy 360 80 1080 34

$useCases = @(
    @{ id="auth";   x=700; y=125; w=400; h=64; label="Login, Logout & Switch Bahasa (ID | EN)"; bg=$bUcBg },
    @{ id="dash";   x=700; y=208; w=400; h=64; label="Lihat Dashboard KPI & Notifikasi In-App"; bg=$bUcBg },
    @{ id="list";   x=700; y=291; w=400; h=64; label="Cari, Filter & Lihat Daftar Pengiriman"; bg=$bUcBg },
    @{ id="map";    x=700; y=374; w=400; h=66; label="Lihat Timeline, Peta Leaflet & Cuaca Open-Meteo"; bg=$bUcCus },
    @{ id="track";  x=410; y=468; w=440; h=66; label="Cek Resi Pribadi & Peta Rute Customer"; bg=$bUcCus },
    @{ id="create"; x=930; y=468; w=460; h=66; label="Buat Pengiriman Baru & Item Kargo"; bg=$bUcBg },
    @{ id="event";  x=930; y=562; w=460; h=66; label="Catat Tracking Event & Evaluasi SLA A/B/C"; bg=$bUcBg },
    @{ id="exc";    x=930; y=656; w=460; h=66; label="Kelola & Selesaikan Shipment Exceptions"; bg=$bUcBg },
    @{ id="api";    x=410; y=572; w=440; h=66; label="Akses REST API (/api/*) via Bearer Token"; bg=$bUcBg },
    @{ id="master"; x=660; y=760; w=480; h=66; label="Kelola Master Kurir & Pelabuhan (/master)"; bg=$bUcAdm },
    @{ id="audit";  x=660; y=850; w=480; h=66; label="Pantau Log Audit Sistem (/audit-logs)"; bg=$bUcAdm },
    @{ id="del";    x=660; y=940; w=480; h=66; label="Hapus Pengiriman via API (DELETE)"; bg=$bUcAdm }
)

$ucMap = @{}
foreach ($uc in $useCases) {
    $g.FillEllipse($uc.bg, $uc.x, $uc.y, $uc.w, $uc.h)
    $g.DrawEllipse($pSlate, $uc.x, $uc.y, $uc.w, $uc.h)
    Draw-CenteredText $g $uc.label $fBody $bDark ($uc.x + 18) $uc.y ($uc.w - 36) $uc.h
    $ucMap[$uc.id] = $uc
}

Draw-Actor $g 170 295 "Customer" $pActor $fBold $bDark
Draw-Actor $g 170 605 "API Client`n(Postman)" $pActor $fBold $bDark
Draw-Actor $g 1630 390 "Logistics`nOperator" $pActor $fBold $bDark
Draw-Actor $g 1630 815 "Administrator`n(Admin)" $pActor $fBold $bDark

foreach ($id in @("auth","dash","list","map","track")) {
    $u = $ucMap[$id]
    $g.DrawLine($pLine, 212, 295, $u.x, ($u.y + $u.h / 2))
}
$g.DrawLine($pLine, 212, 605, $ucMap["api"].x, ($ucMap["api"].y + $ucMap["api"].h / 2))

foreach ($id in @("auth","dash","list","map","create","event","exc")) {
    $u = $ucMap[$id]
    $g.DrawLine($pLine, 1588, 390, ($u.x + $u.w), ($u.y + $u.h / 2))
}
foreach ($id in @("create","event","exc","master","audit","del")) {
    $u = $ucMap[$id]
    $g.DrawLine($pLine, 1588, 815, ($u.x + $u.w), ($u.y + $u.h / 2))
}
Draw-Arrow $g $pNavy 1630 750 1630 515 "inherits" $fBody $bNavy -15

$c1.bmp.Save((Join-Path $outDir "uml_use_case.png"), [System.Drawing.Imaging.ImageFormat]::Png)
$g.Dispose(); $c1.bmp.Dispose()

# ============================================================================
# 2. UML SEQUENCE DIAGRAM: RECORD TRACKING EVENT & SLA VALIDATION
# ============================================================================
$c2 = New-Canvas 1800 980
$g = $c2.g

Draw-CenteredText $g "Sequence Diagram — Alur Pencatatan Tracking Event & Evaluasi SLA" $fTitle $bDark 30 14 1740 42

$lifelines = @(
    @{ name="Operator / Admin"; x=180 },
    @{ name="ShipmentController /`nCargoTraceApiController"; x=510 },
    @{ name="ShipmentLifecycleService"; x=870 },
    @{ name="ShipmentSlaService"; x=1220 },
    @{ name="Database`n(PostgreSQL / MySQL)"; x=1570 }
)

$pDash = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(148, 163, 184)), 2
$pDash.DashStyle = [System.Drawing.Drawing2D.DashStyle]::Dash
$pRet  = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(30, 64, 175)), 2
$pRet.DashStyle = [System.Drawing.Drawing2D.DashStyle]::Dash
$pErr  = New-Object System.Drawing.Pen ([System.Drawing.Color]::FromArgb(185, 28, 28)), 2
$pErr.DashStyle = [System.Drawing.Drawing2D.DashStyle]::Dash
$bErr  = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(185, 28, 28))
$bAltBg = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(254, 242, 242))

foreach ($ll in $lifelines) {
    Draw-RoundRect $g $pNavy $bUcBg ($ll.x - 145) 75 290 66 8
    Draw-CenteredText $g $ll.name $fBold $bDark ($ll.x - 140) 77 280 62
    $g.DrawLine($pDash, $ll.x, 141, $ll.x, 940)
}

Draw-Arrow $g $pActor 180 200 510 200 "1. POST /shipments/{id}/events (atau /api/.../tracking)" $fBody $bDark -36
Draw-Arrow $g $pActor 510 258 870 258 "2. recordTrackingEvent(shipment, validated, user)" $fBody $bDark -36
Draw-Arrow $g $pActor 870 315 1570 315 "3. DB::transaction() + Cek latest tracking_event occurred_at" $fBody $bDark -36

# Alt block
Draw-RoundRect $g $pErr $bAltBg 110 348 1530 132 8
$sfLeft = New-Object System.Drawing.StringFormat
$sfLeft.Alignment = [System.Drawing.StringAlignment]::Near
$g.DrawString("[ALT] Transisi Status Tidak Valid / DELIVERED Mundur / occurred_at Lebih Awal", $fBold, $bErr, 128, 356, $sfLeft)
$sfLeft.Dispose()
Draw-Arrow $g $pErr 870 412 510 412 "throw DomainException" $fBody $bErr -34
Draw-Arrow $g $pErr 510 458 180 458 "HTTP 422 JSON (API) / Redirect Error Validasi (Web)" $fBody $bErr -34

Draw-Arrow $g $pActor 870 532 1570 532 "4. Update shipments.current_status & delivered_at (jika DELIVERED)" $fBody $bDark -36
Draw-Arrow $g $pActor 870 590 1220 590 "5. evaluate(shipment) [Grup A:12j, B:18j, C:24j]" $fBody $bDark -36
Draw-Arrow $g $pRet 1220 645 870 645 "6. Return {is_breached, overdue_hours, severity}" $fBody $bNavy -36
Draw-Arrow $g $pActor 870 702 1570 702 "7. Update is_delayed/delay_hours + Insert tracking_events (append-only)" $fBody $bDark -36
Draw-Arrow $g $pActor 870 760 1570 760 "8. [Jika breached] Create/Update shipment_exceptions (sla_delay, open)" $fBody $bDark -36
Draw-Arrow $g $pActor 870 818 1570 818 "9. Insert notifications (admin, operator, customer) & audit_logs" $fBody $bDark -36
Draw-Arrow $g $pRet 870 875 510 875 "10. Commit Transaction & Return TrackingEvent" $fBody $bNavy -36
Draw-Arrow $g $pRet 510 925 180 925 "11. HTTP 201 JSON (API) / Redirect Flash Success (Web)" $fBody $bNavy -36

$c2.bmp.Save((Join-Path $outDir "uml_sequence_tracking_sla.png"), [System.Drawing.Imaging.ImageFormat]::Png)
$g.Dispose(); $c2.bmp.Dispose()

# ============================================================================
# 3. ENTITY RELATIONSHIP DIAGRAM (ERD - 9 CORE TABLES, ZERO OVERLAP)
# ============================================================================
$c3 = New-Canvas 1800 1160
$g = $c3.g

Draw-CenteredText $g "Entity Relationship Diagram (ERD) — 9 Tabel Inti CargoTrace" $fTitle $bDark 30 12 1740 40

$bHdr    = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(30, 58, 138))
$bWht    = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::White)
$bCard   = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(248, 250, 252))
$fTblHdr = New-Object System.Drawing.Font "Segoe UI", 9.0, ([System.Drawing.FontStyle]::Bold)
$fTblCol = New-Object System.Drawing.Font "Consolas", 7.8, ([System.Drawing.FontStyle]::Regular)

function Draw-Entity($g, [string]$name, [string[]]$cols, [float]$x, [float]$y, [float]$w) {
    $hdrH = 34
    $rowH = 22
    $h = $hdrH + ($cols.Count * $rowH) + 12
    Draw-RoundRect $g $pNavy $bCard $x $y $w $h 6
    $g.FillRectangle($bHdr, $x + 1, $y + 1, $w - 2, $hdrH)
    Draw-CenteredText $g $name $fTblHdr $bWht $x $y $w $hdrH
    $cy = $y + $hdrH + 6
    foreach ($col in $cols) {
        $g.DrawString($col, $fTblCol, $bDark, ($x + 10), $cy)
        $cy += $rowH
    }
    return @{ x=$x; y=$y; w=$w; h=$h; cx=($x+$w/2); cy=($y+$h/2) }
}

function Draw-OrthoRel($g, $pen, [float[]]$xs, [float[]]$ys, [float]$lx, [float]$ly, [string]$card, $font, $brush) {
    for ($i = 0; $i -lt ($xs.Count - 1); $i++) {
        $g.DrawLine($pen, $xs[$i], $ys[$i], $xs[$i+1], $ys[$i+1])
    }
    $bg = New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::White)
    $g.FillRectangle($bg, $lx - 48, $ly - 12, 96, 24)
    $bg.Dispose()
    Draw-CenteredText $g $card $font $brush ($lx - 52) ($ly - 13) 104 26
}

# Clean 3x3 layout with generous gutters:
# Col 1: x=80..520 (w=440), Col 2: x=650..1150 (w=500), Col 3: x=1280..1720 (w=440)
$eUsers     = Draw-Entity $g "users" @("PK id", "   name", "UK email", "IX role", "   password") 80 74 440
$eCarriers  = Draw-Entity $g "carriers" @("PK id", "UK code", "   name", "   contact_email", "   is_active") 680 74 440
$eLocations = Draw-Entity $g "locations" @("PK id", "UK code", "   name", "IX city, country", "   latitude, longitude") 1280 74 440

$eItems     = Draw-Entity $g "shipment_items" @("PK id", "FK shipment_id", "   sku", "   item_name", "   quantity, weight_kg", "   declared_value") 80 425 440
$eShipments = Draw-Entity $g "shipments" @("PK id", "UK shipment_number", "FK customer_id -> users", "FK carrier_id -> carriers", "FK origin_location_id", "FK destination_location_id", "   group_code (A/B/C)", "   delay_threshold_hours", "   current_status, cargo_type", "   expected/estimated_arrival_at", "   is_delayed, delay_hours") 640 355 520
$eEvents    = Draw-Entity $g "tracking_events" @("PK id", "FK shipment_id", "FK location_id (nullable)", "FK created_by -> users", "   status, event_type", "   location_label, lat/lng", "   description, occurred_at") 1280 420 440

$eNotifs    = Draw-Entity $g "notifications" @("PK id", "FK user_id -> users", "FK shipment_id (nullable)", "   title, message, type", "   read_at") 80 820 440
$eExcepts   = Draw-Entity $g "shipment_exceptions" @("PK id", "FK shipment_id", "FK reported_by / resolved_by", "   exception_type, severity", "   status, notes", "   detected_at, resolved_at") 640 820 520
$eAudits    = Draw-Entity $g "audit_logs" @("PK id", "FK actor_id -> users", "   action", "   entity_type, entity_id", "   metadata (json), created_at") 1280 820 440

# Orthogonal gutter routing (ZERO crossings over boxes!)
# 1. users -> shipments (via x=520 -> x=585 -> y=395 -> x=640)
Draw-OrthoRel $g $pLine @(520, 585, 585, 640) @(195, 195, 395, 395) 585 295 "1:N" $fBold $bNavy

# 2. carriers -> shipments (vertical)
Draw-OrthoRel $g $pLine @(900, 900) @(230, 355) 900 295 "1:N" $fBold $bNavy

# 3. locations -> shipments (via x=1280 -> x=1215 -> y=395 -> x=1160)
Draw-OrthoRel $g $pLine @(1280, 1215, 1215, 1160) @(195, 195, 395, 395) 1215 335 "1:N (2x)" $fBold $bNavy

# 4. shipments -> shipment_items (horizontal)
Draw-OrthoRel $g $pLine @(640, 520) @(510, 510) 580 510 "1:N" $fBold $bNavy

# 5. shipments -> tracking_events (horizontal)
Draw-OrthoRel $g $pLine @(1160, 1280) @(510, 510) 1220 510 "1:N" $fBold $bNavy

# 6. locations -> tracking_events (vertical)
Draw-OrthoRel $g $pLine @(1500, 1500) @(230, 420) 1500 325 "1:N" $fBold $bNavy

# 7. shipments -> shipment_exceptions (vertical)
Draw-OrthoRel $g $pLine @(900, 900) @(643, 820) 900 730 "1:N" $fBold $bNavy

# 8. shipments -> notifications (via bottom-left gutter: x=640 -> x=585 -> y=875 -> x=520)
Draw-OrthoRel $g $pLine @(640, 585, 585, 520) @(605, 605, 875, 875) 585 740 "1:N" $fBold $bNavy

# 9. users -> notifications (far-left gutter x=35)
Draw-OrthoRel $g $pLine @(80, 35, 35, 80) @(150, 150, 895, 895) 35 510 "1:N" $fBold $bNavy

# 10. users -> tracking_events & audit_logs (top gutter y=58? No, between row 1 & 2 via y=290 -> x=1755 -> down!)
# Route users (right edge x=520, y=130) -> (555,130) -> (555,280) -> (1755,280) -> (1755,895) -> (1720,895)
Draw-OrthoRel $g $pLine @(520, 555, 555, 1755, 1755, 1720) @(130, 130, 280, 280, 895, 895) 1755 560 "1:N" $fBold $bNavy

$c3.bmp.Save((Join-Path $outDir "erd_cargotrace.png"), [System.Drawing.Imaging.ImageFormat]::Png)
$g.Dispose(); $c3.bmp.Dispose()

Write-Host "Regenerated 3 clean diagrams in $outDir"
