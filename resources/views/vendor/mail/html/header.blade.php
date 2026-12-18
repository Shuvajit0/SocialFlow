@props(['url'])
{{-- SocialFlow lettermark in HTML and CSS (SVG doesn't show in many mail clients). --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
<table role="presentation" cellpadding="0" cellspacing="0" style="margin: 0 auto;">
<tr>
<td style="width: 32px; height: 32px; background-color: #0a0a0a; border-radius: 7px; color: #fafafa; font-family: -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 14px; font-weight: 700; letter-spacing: 0.5px; line-height: 32px; text-align: center;" data-brand-mark>SF</td>
<td style="padding-left: 10px; color: #0a0a0a; font-family: -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 18px; font-weight: 600;">{!! $slot !!}</td>
</tr>
</table>
</a>
</td>
</tr>
