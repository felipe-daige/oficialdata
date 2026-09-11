@props([
    // Fontes de busca por documento habilitadas. Vazio esconde o botão do meio — e aí a cobertura
    // toma a linha inteira do celular, senão sobra uma célula vazia ao lado dela.
    'fontesBusca' => [],
    // Quais ações a tela oferece. A vigilância não cadastra processo (ela assina PARTE), então
    // entra só com a cobertura — e a mesma fileira serve as três telas sem cópia de markup.
    'busca' => true,
    'monitorar' => true,
    // Controle de abertura da cobertura. Cada tela tem o seu (o painel e o acervo usam o toggler
    // genérico; a vigilância tem o `vigilanciaCobertura`, que coordena as outras caixas dela).
    'coberturaAcao' => null,
])
@php
    // "Cobertura" curto só vale onde o botão DIVIDE a fileira com outro. Sozinho na linha, num
    // botão de 300px, ele lê como rótulo cortado — aí vai o nome inteiro.
    $temBusca = $busca && count($fontesBusca) > 0;
    $compacto = $temBusca || $monitorar;
@endphp

{{-- ═══ Ações do cabeçalho do produto processual ═══
     O MESMO trio nas duas portas de entrada (`/app/processos` e `/app/processos/acervo`): metade
     dos links do produto cai no acervo, e o usuário que entra por lá tem de encontrar as mesmas
     três ações, no mesmo lugar e com o mesmo rótulo. Era bloco duplicado byte a byte nas duas
     views — o tipo de cópia que só se descobre desalinhada depois que alguém mexe numa delas.

     Ordem: os dois caminhos para cadastrar refletem o que o usuário TEM em mãos — quem sabe o
     número digita; quem só tem o cliente na frente parte do CPF/CNPJ e deixa o tribunal listar.
     Sem o segundo, montar a carteira de um cliente com 30 processos era colar 30 números à mão.

     Celular: grade de duas colunas de largura total, não `flex-wrap`. Empilhados por wrap, os
     botões saíam um por linha, cada um com a largura do próprio texto e alinhados à esquerda —
     três degraus soltos dentro da faixa. A ação principal ocupa a linha inteira; as secundárias
     dividem a de cima.

     Os ids (`btn-buscar-documento`, `btn-novo-processo`) são o contrato com o JS das duas telas,
     que liga os handlers por `getElementById` — não renomear sem procurar os dois lados. --}}
<div {{ $attributes->merge(['class' => 'w-full sm:w-auto mt-3 sm:mt-0 grid grid-cols-2 gap-2 sm:flex sm:items-center']) }}>
    {{-- Sem o botão de busca sobra uma célula vazia ao lado: aí a cobertura toma a linha. --}}
    {{-- `acao` vazia deixa o componente cair no toggler genérico dele (o painel e o acervo); a
         vigilância passa o `vigilanciaCobertura`, que também coordena as outras caixas da tela. --}}
    @if($coberturaAcao)
        <x-botao-cobertura :acao="$coberturaAcao" :compacto="$compacto"
                           :class="$temBusca ? '' : 'col-span-2 sm:col-span-1'" />
    @else
        <x-botao-cobertura :compacto="$compacto"
                           :class="$temBusca ? '' : 'col-span-2 sm:col-span-1'" />
    @endif

    @if($temBusca)
        <x-botao-faixa id="btn-buscar-documento">
            <span class="sm:hidden">Buscar CPF/CNPJ</span>
            <span class="hidden sm:inline">Buscar por CPF/CNPJ</span>
        </x-botao-faixa>
    @endif

    @if($monitorar)
        <x-botao-faixa variante="principal" id="btn-novo-processo" class="col-span-2 sm:col-span-1">
            Buscar por número CNJ
        </x-botao-faixa>
    @endif
</div>
