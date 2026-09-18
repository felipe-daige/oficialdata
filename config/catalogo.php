<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Catálogo comercial em PDF
    |--------------------------------------------------------------------------
    |
    | A pasta onde `catalogo:pdf` grava o HTML e o contêiner de RPA imprime o PDF de volta. É um
    | caminho ABSOLUTO de propósito: `storage/app/catalogo` é o volume compartilhado entre os dois
    | contêineres (montado como `/dados/app/catalogo` no RPA), e o disco `local` do Laravel tem
    | root em `storage/app/private` desde o Laravel 11 — usá-lo poria o arquivo onde o Chrome de
    | lá não enxerga.
    |
    | Existe como config para o teste apontar noutro lugar sem escrever no storage de verdade.
    |
    */
    'pasta' => env('CATALOGO_PASTA', storage_path('app/catalogo')),
];
