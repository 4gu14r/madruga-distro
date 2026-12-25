
@props(['url'])

@php
    $logoPath = public_path(config('mail.brand.logo_path', 'imgs/madruga1.png'));
    $logoAvailable = is_file($logoPath);
@endphp

<tr>
    <td
        class="header"
        align="center"
        style="background-color: #ffffff; padding: 28px 20px 24px; text-align: center; border-bottom: 4px solid #D9A900;"
    >
        <a href="{{ $url }}" style="display: inline-block; text-decoration: none;">

            @if ($logoAvailable)
                <img
                    src="cid:{{ config('mail.brand.logo_cid') }}"
                    alt="Madruga - Distribuidora & Tabacaria"
                    width="180"
                    style="display: block; width: 180px; max-width: 100%; height: auto; margin: 0 auto 12px; border: 0;"
                >
            @endif

            <span
                style="display: block; color: #D9A900; font-size: 27px; font-weight: 900; letter-spacing: 2px; line-height: 32px; text-align: center;"
            >
                MADRUGA
            </span>

            <span
                style="display: block; margin-top: 3px; color: #303030; font-size: 11px; font-weight: 800; letter-spacing: 2px; line-height: 18px; text-align: center;"
            >
                DISTRIBUIDORA &amp; TABACARIA
            </span>

        </a>
    </td>
</tr>
