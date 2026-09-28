@push('structured-data')
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'Organization',
    '@id' => \App\Support\Marca::url('/#organization'),
    'name' => \App\Support\Marca::nome(),
    // Grafia separada e nome anterior: o Google usa alternateName para casar a busca pela marca
    // ("Oficial Data") com o site, e o domínio legado segue redirecionando para cá.
    'alternateName' => ['Oficial Data', 'FiscalDock'],
    'url' => \App\Support\Marca::url(),
    'mainEntityOfPage' => \App\Support\Marca::url('/sobre'),
    'logo' => asset('binary_files/logo/oficialdata-icon-512.png'),
    'description' => 'Plataforma brasileira de consultas e monitoramento contínuo para operações contábeis, jurídicas e imobiliárias.',
    'areaServed' => ['@type' => 'Country', 'name' => 'Brasil'],
    'knowsAbout' => [
        'Consultas em fontes oficiais', 'Monitoramento de CNPJ e CPF', 'Monitoramento processual',
        'Certidões', 'Due diligence', 'SPED', 'EFD ICMS/IPI', 'EFD PIS/COFINS',
        'BI fiscal', 'Reforma tributária', 'Matrícula de imóveis',
    ],
    'contactPoint' => [
        '@type' => 'ContactPoint',
        'telephone' => '+55'.\App\Support\TelefoneBr::canonico(config('support.comercial_telefone')),
        'email' => \App\Support\Marca::emailContato(),
        'contactType' => 'customer support',
        'areaServed' => 'BR',
        'availableLanguage' => 'Portuguese',
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'WebSite',
    '@id' => \App\Support\Marca::url('/#website'),
    'publisher' => ['@id' => \App\Support\Marca::url('/#organization')],
    'name' => \App\Support\Marca::nome(),
    'alternateName' => ['Oficial Data'],
    'url' => \App\Support\Marca::url(),
    'inLanguage' => 'pt-BR',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endpush
