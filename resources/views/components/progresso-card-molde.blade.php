{{--
    Molde do cartão de espera — a ponte entre servidor e runtime.

    Quem cria cartão DEPOIS do clique (drawer da investigação, reconsulta do lote, lote da
    vigilância) não pode incluir Blade e não deve montar markup próprio: clona este molde via
    `ProgressoCard.montar(alvo)`. É o que mantém UMA cópia do desenho servindo os dois mundos.

    `<template>` é inerte: não pinta, não baixa nada, não custa layout.

    Spec: docs/plataforma/design-system/progresso-card.md
--}}
<template data-progresso-molde>
    <x-progresso-card />
</template>
