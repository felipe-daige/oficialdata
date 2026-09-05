{{--
    Nome do alvo na linha do lote.

    🔴 Alvo sem nome exibia "Sem razão social" como TEXTO MORTO: o usuário via o problema e não
    tinha para onde ir resolvê-lo. O documento sem nome não fica só aqui — ele reaparece na fita, no
    PDF do comprovante e no e-mail de alerta, e cada tela repetia o mesmo beco. Agora a ausência é o
    próprio atalho para a ficha, onde o nome se preenche.

    Alvo digitado avulso sem cadastro (`perfil_url` nulo) continua como texto: não há ficha para
    abrir, e um link quebrado é pior que um rótulo honesto.

    @param array $resultado  linha do lote (razao_social, perfil_url)
--}}
@if(!empty($resultado['razao_social']))
    @if(!empty($resultado['perfil_url']))
        <a href="{{ $resultado['perfil_url'] }}" data-link title="{{ $resultado['razao_social'] }}"
           class="block truncate text-gray-900 hover:text-gray-600 hover:underline font-medium">{{ $resultado['razao_social'] }}</a>
    @else
        <span class="block truncate font-medium" title="{{ $resultado['razao_social'] }}">{{ $resultado['razao_social'] }}</span>
    @endif
@elseif(!empty($resultado['perfil_url']))
    <a href="{{ $resultado['perfil_url'] }}" data-link
       title="Este documento está sem nome. Abrir a ficha para preencher."
       class="inline-flex items-center gap-1 truncate font-medium text-gray-500 hover:text-gray-800 hover:underline">
        <svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
        </svg>
        <span class="truncate">Adicionar nome</span>
    </a>
@else
    <span class="block truncate font-medium text-gray-400">{{ ($resultado['is_cpf'] ?? false) ? 'Sem nome' : 'Sem razão social' }}</span>
@endif
