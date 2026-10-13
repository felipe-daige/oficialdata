<link rel="stylesheet" href="{{ asset('css/colaboracao.css') }}?v={{ filemtime(public_path('css/colaboracao.css')) }}">
@if(session('success'))
    <div class="colab-notice" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="colab-notice colab-errors" role="alert">
        <p class="font-semibold">Revise os dados antes de continuar.</p>
        <ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul>
    </div>
@endif
