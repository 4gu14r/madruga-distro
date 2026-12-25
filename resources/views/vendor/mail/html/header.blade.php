@props(['url'])

@php
    $brandName = config('mail.brand.name', 'Madruga Distro');
    $logoPath = public_path(config('mail.brand.logo_path', 'imgs/madruga1.png'));
    $logoAvailable = is_file($logoPath);
@endphp

<tr>
    <td
        class="header"
        align="center"
        style="background-color: #ffffff; border-bottom: 4px solid #2563eb; padding: 30px 20px 24px; text-align: center;"
    >
        <a href="{{ $url }}" style="display: inline-block; color: #111827; text-decoration: none;">
            @if ($logoAvailable)
                <img
                    src="cid:{{ config('mail.brand.logo_cid') }}"
                    alt="{{ $brandName }}"
                    width="112"
                    class="logo"
                    style="display: block; width: 112px; max-width: 112px; height: auto; margin: 0 auto; border: 0; outline: none; text-decoration: none;"
                >
            @else
                <span style="display: block; color: #111827; font-size: 21px; font-weight: 800;">
                    {{ $brandName }}
                </span>
            @endif
        </a>
        <p
            style="margin: 12px 0 0; color: #111827; font-size: 16px; font-weight: 800; letter-spacing: 1.5px; line-height: 22px; text-align: center;"
        >
            {{ mb_strtoupper($brandName) }}
        </p>
    </td>
</tr>
