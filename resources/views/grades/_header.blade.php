<table class="header">
    <tr>
        <td style="width: 44px;"><table class="mark" cellspacing="0" cellpadding="0"><tr><td>FO</td></tr></table></td>
        <td>
            @if ($university)
                <div class="university">{{ $university }}</div>
            @endif
            <div class="institution">{{ $institution }}</div>
            <div class="title">{{ $title }}</div>
            <div class="subtitle">{{ $subtitle }}</div>
        </td>
        <td class="meta" style="width: 190px;">
            {!! $meta !!}
            <div>Generado <strong>{{ $generatedAt->format('d/m/Y H:i') }}</strong></div>
        </td>
    </tr>
</table>
