{{-- O papel do cartório: no celular abre logo abaixo da linha tocada; no computador, na largura toda, abaixo do dono. --}}
@verbatim
<div class="t-mat-papel t-claro">
    <div><h4>{{papel.codigo}}</h4><p>{{papel.trecho}}</p></div>
    <div><strong>Em português</strong><p>{{papel.explica}}</p>
@endverbatim
        @unless ($publica ?? false)
@verbatim
        <sc-if value="{{pdf}}"><button type="button" class="t-mat-acao" onclick="{{verPdf}}">Ver no PDF</button></sc-if>
@endverbatim
        @endunless
@verbatim
    </div>
</div>
@endverbatim
