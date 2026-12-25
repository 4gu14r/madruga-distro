@props(['url'])

@php
    $logoUrl = rtrim((string) config('app.url'), '/') . '/imgs/madruga1.png';
    $brandName = config('app.name', 'Madruga Distro');
@endphp

<tr>
    <td
        class="header"
        align="center"
        style="background-color: #ffffff; border-bottom: 3px solid #2563eb; padding: 24px 20px 20px; text-align: center;"
    >
        <a href="{{ $url }}" style="display: inline-block; color: #1f2937; text-decoration: none;">
            <img
                src="{{ $logoUrl }}"
                alt="{{ $brandName }}"
                width="88"
                class="logo"
                style="display: block; width: 88px; max-width: 88px; height: auto; margin: 0 auto; border: 0; outline: none; text-decoration: none;"
            >
        </a>
        <p
            style="margin: 12px 0 0; color: #1f2937; font-size: 17px; font-weight: 700; line-height: 22px; text-align: center;"
        >
            {{ $brandName }}
        </p>
    </td>
</tr>
