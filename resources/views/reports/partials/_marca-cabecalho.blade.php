{{-- Lockup compartilhado: símbolo e wordmark alinhados; título completo em linha própria. --}}
@php $marcaDoPdf = ($marcaPdf ?? null) ?: \App\Support\Reports\MarcaPdf::oficialData(); @endphp
<div style="word-wrap:break-word;">
    <span style="display:inline-block; position:relative; width:22px; height:22px; background-color:{{ $marcaDoPdf->caixa }}; border-radius:5px; vertical-align:middle;"><img src="{{ $marcaDoPdf->simbolo }}" alt="" width="17" height="17" style="position:absolute; left:2.5px; top:2.5px; width:17px; height:17px; margin:0;"></span>
    <span style="font-family:'InterXB', sans-serif; font-size:10.5pt; color:#0f1a29; vertical-align:middle; margin-left:7px;">{{ $marcaDoPdf->nome }}</span>
    <div style="margin-left:29px; font-size:9pt; color:#526175; line-height:1.3;">{{ $titulo }}</div>
</div>
