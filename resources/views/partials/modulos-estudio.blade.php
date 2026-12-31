{{-- A versão dos módulos importados por outro módulo. Sem ela o navegador reaproveita o arquivo por até uma hora
     e, logo depois de um deploy, junta módulo novo com antigo: a tela inteira para. Vem antes de qualquer módulo. --}}
<script type="importmap">{!! json_encode(['imports' => collect(glob(public_path('js/estudio*.js')))
    ->mapWithKeys(fn ($arquivo) => ['/js/'.basename($arquivo) => '/js/'.basename($arquivo).'?v='.filemtime($arquivo)])], JSON_UNESCAPED_SLASHES) !!}</script>
