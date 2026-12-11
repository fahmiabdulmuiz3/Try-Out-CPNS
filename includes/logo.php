<?php
/**
 * Render Logo CPNS SMART By Ilham Gulo
 */
function render_brand_logo(int $size = 38, bool $darkBg = false): string
{
    $src = e(base_url('public/img/logo-asn.png?v=2'));
    $bgStyle = $darkBg
        ? 'background: rgba(255,255,255,0.95); padding: 2px;'
        : 'background: transparent; padding: 0;';
    return '<img src="' . $src . '" alt="Logo CPNS SMART By Ilham Gulo" width="' . $size . '" height="' . $size . '" class="rounded-3 flex-shrink-0" style="object-fit: contain; ' . $bgStyle . '">';
}

/**
 * Render Teks Brand "CPNS SMART By Ilham Gulo"
 */
function render_brand_title(bool $darkBg = false, string $extraClass = ''): string
{
    $smartClass = $darkBg ? 'text-info' : 'text-primary';
    $byClass = $darkBg ? 'text-white-50' : 'text-muted';
    return '<span class="' . e($extraClass) . '">CPNS <span class="' . $smartClass . '">SMART</span> <small class="fw-normal ' . $byClass . '" style="font-size: 0.65em; letter-spacing: 0;">By Ilham Gulo</small></span>';
}
