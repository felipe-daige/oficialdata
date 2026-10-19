<div class="min-h-screen bg-gray-100">
    <div class="admin-page max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 flex flex-col min-[380px]:flex-row min-[380px]:items-start min-[380px]:justify-between gap-2">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Novo usuário</h1>
            </div>
            <a data-admin-button="secondary" href="{{ route('app.admin.usuarios.index') }}" data-link class="admin-action inline-flex items-center text-sm">← Voltar</a>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'usuarios'])

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">
                <ul class="list-disc pl-4">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        @include('autenticado.admin.usuarios._form')
    </div>
</div>
