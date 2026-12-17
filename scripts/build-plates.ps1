$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing

$workspace = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$plateDir = Join-Path $workspace 'assets\plates'
New-Item -ItemType Directory -Force -Path $plateDir | Out-Null

function Save-ScaledPng {
    param(
        [Parameter(Mandatory)] [string] $Source,
        [Parameter(Mandatory)] [string] $Destination,
        [Parameter(Mandatory)] [int] $Width,
        [Parameter(Mandatory)] [int] $Height
    )

    $sourceImage = [System.Drawing.Image]::FromFile($Source)
    try {
        $bitmap = New-Object System.Drawing.Bitmap($Width, $Height, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
        try {
            $bitmap.SetResolution(96, 96)
            $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
            try {
                $graphics.CompositingMode = [System.Drawing.Drawing2D.CompositingMode]::SourceCopy
                $graphics.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality
                $graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
                $graphics.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
                $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::HighQuality
                $graphics.DrawImage($sourceImage, (New-Object System.Drawing.Rectangle(0, 0, $Width, $Height)))
            }
            finally {
                $graphics.Dispose()
            }
            $bitmap.Save($Destination, [System.Drawing.Imaging.ImageFormat]::Png)
        }
        finally {
            $bitmap.Dispose()
        }
    }
    finally {
        $sourceImage.Dispose()
    }
}

function Save-ContainedPng {
    param(
        [Parameter(Mandatory)] [string] $Source,
        [Parameter(Mandatory)] [string] $Destination,
        [Parameter(Mandatory)] [int] $Width,
        [Parameter(Mandatory)] [int] $Height
    )

    $sourceImage = [System.Drawing.Image]::FromFile($Source)
    try {
        $bitmap = New-Object System.Drawing.Bitmap($Width, $Height, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
        try {
            $bitmap.SetResolution(96, 96)
            $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
            try {
                $graphics.Clear([System.Drawing.Color]::Transparent)
                $graphics.CompositingMode = [System.Drawing.Drawing2D.CompositingMode]::SourceCopy
                $graphics.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality
                $graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
                $graphics.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
                $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::HighQuality

                $scale = [Math]::Min($Width / $sourceImage.Width, $Height / $sourceImage.Height)
                $drawWidth = [int][Math]::Round($sourceImage.Width * $scale)
                $drawHeight = [int][Math]::Round($sourceImage.Height * $scale)
                $left = [int][Math]::Round(($Width - $drawWidth) / 2)
                $top = [int][Math]::Round(($Height - $drawHeight) / 2)
                $graphics.DrawImage($sourceImage, (New-Object System.Drawing.Rectangle($left, $top, $drawWidth, $drawHeight)))
            }
            finally {
                $graphics.Dispose()
            }
            $bitmap.Save($Destination, [System.Drawing.Imaging.ImageFormat]::Png)
        }
        finally {
            $bitmap.Dispose()
        }
    }
    finally {
        $sourceImage.Dispose()
    }
}

function Save-CoverPng {
    param(
        [Parameter(Mandatory)] [string] $Source,
        [Parameter(Mandatory)] [string] $Destination,
        [Parameter(Mandatory)] [int] $Width,
        [Parameter(Mandatory)] [int] $Height,
        [double] $VerticalPosition = 0.84
    )

    $sourceImage = [System.Drawing.Image]::FromFile($Source)
    try {
        $targetRatio = $Width / $Height
        $sourceRatio = $sourceImage.Width / $sourceImage.Height
        if ($sourceRatio -gt $targetRatio) {
            $cropHeight = $sourceImage.Height
            $cropWidth = [int][Math]::Round($cropHeight * $targetRatio)
            $cropX = [int][Math]::Round(($sourceImage.Width - $cropWidth) / 2)
            $cropY = 0
        }
        else {
            $cropWidth = $sourceImage.Width
            $cropHeight = [int][Math]::Round($cropWidth / $targetRatio)
            $cropX = 0
            $availableY = $sourceImage.Height - $cropHeight
            $cropY = [int][Math]::Round($availableY * $VerticalPosition)
        }

        $bitmap = New-Object System.Drawing.Bitmap($Width, $Height, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
        try {
            $bitmap.SetResolution(96, 96)
            $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
            try {
                $graphics.CompositingMode = [System.Drawing.Drawing2D.CompositingMode]::SourceCopy
                $graphics.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality
                $graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
                $graphics.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
                $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::HighQuality
                $destinationRect = New-Object System.Drawing.Rectangle(0, 0, $Width, $Height)
                $sourceRect = New-Object System.Drawing.Rectangle($cropX, $cropY, $cropWidth, $cropHeight)
                $graphics.DrawImage($sourceImage, $destinationRect, $sourceRect, [System.Drawing.GraphicsUnit]::Pixel)
            }
            finally {
                $graphics.Dispose()
            }
            $bitmap.Save($Destination, [System.Drawing.Imaging.ImageFormat]::Png)
        }
        finally {
            $bitmap.Dispose()
        }
    }
    finally {
        $sourceImage.Dispose()
    }
}

$markSource = Join-Path $workspace 'public\assets\brand\gss-mark.png'
$photoSource = Join-Path $workspace 'public\assets\brand\gss-hero-facility.png'
Save-ContainedPng -Source $markSource -Destination (Join-Path $plateDir 'nav-logo.png') -Width 600 -Height 232
Save-CoverPng -Source $photoSource -Destination (Join-Path $plateDir 'hero-photo.png') -Width 2508 -Height 930 -VerticalPosition 0.84

$nav = New-Object System.Drawing.Bitmap(2508, 120, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
try {
    $nav.SetResolution(96, 96)
    $graphics = [System.Drawing.Graphics]::FromImage($nav)
    try {
        $graphics.Clear([System.Drawing.ColorTranslator]::FromHtml('#085858'))
        $graphics.CompositingMode = [System.Drawing.Drawing2D.CompositingMode]::SourceOver
        $graphics.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality
        $graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
        $graphics.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
        $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::HighQuality

        $mark = [System.Drawing.Image]::FromFile($markSource)
        try {
            $graphics.DrawImage($mark, (New-Object System.Drawing.Rectangle(120, 26, 198, 66)))
        }
        finally {
            $mark.Dispose()
        }
    }
    finally {
        $graphics.Dispose()
    }
    $nav.Save((Join-Path $plateDir 'nav-bar.png'), [System.Drawing.Imaging.ImageFormat]::Png)
}
finally {
    $nav.Dispose()
}

$photoPath = Join-Path $plateDir 'hero-photo.png'
$contour = New-Object System.Drawing.Bitmap($photoPath)
try {
    $graphics = [System.Drawing.Graphics]::FromImage($contour)
    try {
        $graphics.CompositingMode = [System.Drawing.Drawing2D.CompositingMode]::SourceOver
        $graphics.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality
        $graphics.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
        $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias

        $pen = New-Object System.Drawing.Pen([System.Drawing.Color]::FromArgb(232, 255, 255, 255), 2.25)
        try {
            $pen.StartCap = [System.Drawing.Drawing2D.LineCap]::Round
            $pen.EndCap = [System.Drawing.Drawing2D.LineCap]::Round
            $pen.LineJoin = [System.Drawing.Drawing2D.LineJoin]::Round

            $upper = New-Object System.Drawing.Drawing2D.GraphicsPath
            try {
                $upper.StartFigure()
                $upper.AddBezier(1715, 224, 1857, 206, 1932, 187, 2022, 189)
                $upper.AddBezier(2022, 189, 2112, 192, 2146, 161, 2221, 131)
                $upper.AddBezier(2221, 131, 2322, 92, 2427, 89, 2508, 87)
                $graphics.DrawPath($pen, $upper)
            }
            finally {
                $upper.Dispose()
            }

            $lower = New-Object System.Drawing.Drawing2D.GraphicsPath
            try {
                $lower.StartFigure()
                $lower.AddBezier(0, 894, 260, 862, 388, 809, 560, 804)
                $lower.AddBezier(560, 804, 718, 798, 770, 836, 905, 826)
                $lower.AddBezier(905, 826, 1052, 815, 1130, 759, 1254, 746)
                $graphics.DrawPath($pen, $lower)
            }
            finally {
                $lower.Dispose()
            }
        }
        finally {
            $pen.Dispose()
        }
    }
    finally {
        $graphics.Dispose()
    }
    $tempPhoto = Join-Path $plateDir 'hero-photo-composited.png'
    $contour.Save($tempPhoto, [System.Drawing.Imaging.ImageFormat]::Png)
}
finally {
    $contour.Dispose()
}

Move-Item -LiteralPath $tempPhoto -Destination $photoPath -Force

Write-Output "Built plates in $plateDir"
