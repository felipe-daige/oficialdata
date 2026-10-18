{{-- Apresentação da entrada API; autenticação e formulário continuam compartilhados. --}}
@include('api_docs.partials.paleta')
<link rel="stylesheet" href="{{ asset('css/api-login.css') }}?v={{ filemtime(public_path('css/api-login.css')) }}">
@include('landing_page.auth.login', ['loginApi' => true])
