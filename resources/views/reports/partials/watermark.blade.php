@php
    $wmLogoUri = $watermarkLogoUri ?? null;
    $wmWidth = $watermarkLogoWidth ?? 210;
    $wmHeight = $watermarkLogoHeight ?? 210;
    $wmTitle = strtoupper($watermarkSchoolName ?? 'VOKATRACK');
    $wmSub = $watermarkSubtitle ?? 'DOKUMEN RESMI SISTEM PKL VOKATRACK';
@endphp
<style>
    .pdf-page-watermark {
        position: fixed;
        top: 50%;
        left: 50%;
        width: 340px;
        height: 290px;
        margin-left: -170px;
        margin-top: -145px;
        text-align: center;
        z-index: -1000;
        opacity: 0.065;
    }
    .pdf-page-watermark-inner {
        width: 100%;
        height: 100%;
        border-collapse: collapse;
    }
    .pdf-page-watermark-inner td {
        vertical-align: middle;
        text-align: center;
        padding: 0;
        border: none;
    }
    .pdf-page-watermark-title {
        margin-top: 10px;
        font-size: 13pt;
        font-weight: bold;
        letter-spacing: 2px;
        color: #0B2B25;
        text-transform: uppercase;
    }
    .pdf-page-watermark-sub {
        margin-top: 3px;
        font-size: 8pt;
        font-weight: bold;
        letter-spacing: 1.5px;
        color: #334155;
        text-transform: uppercase;
    }
</style>
<div class="pdf-page-watermark">
    <table class="pdf-page-watermark-inner">
        <tr>
            <td>
                @if(!empty($wmLogoUri))
                    <img src="{{ $wmLogoUri }}" alt="Watermark" style="width: {{ $wmWidth }}px; height: {{ $wmHeight }}px;">
                @endif
                <div class="pdf-page-watermark-title">{{ $wmTitle }}</div>
                <div class="pdf-page-watermark-sub">{{ $wmSub }}</div>
            </td>
        </tr>
    </table>
</div>
