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
    'sameAs' => [\App\Support\Marca::instagramUrl()],
    'logo' => asset('binary_files/logo/oficialdata-icon-512.png'),
    'description' => 'Plataforma brasileira de consultas de CPF/CNPJ, investigação, monitoramento processual, cálculos judiciais, relatórios e organização de escritórios.',
    'areaServed' => ['@type' => 'Country', 'name' => 'Brasil'],
    'knowsAbout' => [
        'Consultas em fontes oficiais', 'Monitoramento de CNPJ e CPF', 'Monitoramento processual',
        'Certidões', 'Due diligence', 'SPED', 'EFD ICMS/IPI', 'EFD PIS/COFINS',
        'BI fiscal', 'Reforma tributária', 'Matrícula de imóveis',
        'Investigação de CPF e CNPJ', 'Cálculos judiciais e processuais', 'Relatórios e dossiês',
        'Organização do escritório de advocacia', 'Tarefas e revisão de entregas', 'Chat da equipe',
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
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'SoftwareApplication',
    '@id' => \App\Support\Marca::url('/#software'),
    'name' => \App\Support\Marca::nome(),
    'url' => \App\Support\Marca::url('/'),
    'applicationCategory' => 'BusinessApplication',
    'operatingSystem' => 'Web',
    'inLanguage' => 'pt-BR',
    'publisher' => ['@id' => \App\Support\Marca::url('/#organization')],
    'featureList' => collect(\App\Support\Landing\FerramentasPublicas::all())
        ->map(fn ($ferramenta) => $ferramenta['nome'].': '.$ferramenta['resumo'].' '.$ferramenta['nota'])->values()->all(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
</script>
@if(isset($produto))
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'Service',
    '@id' => ($seo['canonical'] ?? url()->current()).'#service',
    'url' => $seo['canonical'] ?? url()->current(),
    'name' => $produto['nome'],
    'description' => $produto['resumo'].' '.$produto['nota'],
    'serviceType' => $produto['nome'],
    'provider' => ['@id' => \App\Support\Marca::url('/#organization')],
    'areaServed' => ['@type' => 'Country', 'name' => 'Brasil'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
</script>
@endif
@endpush
