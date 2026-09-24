<?php

/**
 * Vocabulário do painel de marketing.
 *
 * 🔴 Modelos de mensagem moram AQUI e não no código da tela: quem escreve a abordagem é a pessoa
 * de marketing, e trocar uma frase não pode exigir mexer em Blade. A mensagem sai do WhatsApp ou
 * do e-mail da própria pessoa — o sistema só monta o texto e abre o aplicativo.
 *
 * Placeholders disponíveis (o que não existir no cadastro some da frase, sem deixar buraco):
 *   {primeiro_nome}  primeiro nome, ou "tudo bem" quando o cadastro veio sem nome
 *   {agente}         primeiro nome de QUEM ESTÁ ABORDANDO (o ator, nunca o dono da conta), ou
 *                    "a equipe" quando o cadastro não tem nome — nunca derruba o modelo
 *   {nome}           nome completo
 *   {empresa}        empresa declarada
 *   {objetivo}       o que a pessoa disse que quer fazer primeiro, em minúscula
 *   {perfil}         perfil declarado (advogado, contador, imobiliária, …)
 *
 * `personas` restringe o modelo a quem declarou aquele perfil; lista vazia = serve para todos.
 */
return [

    'modelos' => [
        [
            'slug' => 'boas-vindas',
            'titulo' => 'Boas-vindas',
            'quando' => 'Primeiro contato, logo depois do cadastro.',
            'personas' => [],
            'assunto' => 'OficialData — como é sua rotina de consultas?',
            // 🔴 Só `{primeiro_nome}` e `{agente}` aqui, de propósito: os dois sempre resolvem.
            // Modelo com placeholder vazio é DESCARTADO inteiro, e este é o primeiro da lista —
            // o texto que o rascunho do WhatsApp abre por padrão. Usar `{perfil}` ou `{objetivo}`
            // faria o painel abrir calado com outra mensagem para quem não respondeu o cadastro.
            //
            // "Posso ajudar em alguma coisa?" é pergunta de sim ou não: convida o "não, obrigado"
            // e não descobre nada. Duas perguntas abertas no lugar — rotina e fonte específica —
            // que é o que decide se a plataforma serve para a pessoa.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Vi que você criou sua conta.\n\nPara eu te ajudar direito: como é sua rotina de consultas hoje, e tem alguma fonte específica que você precisa consultar?",
        ],
        [
            'slug' => 'objetivo',
            'titulo' => 'Pelo que a pessoa quer fazer',
            'quando' => 'Primeiro contato de quem respondeu o questionário do cadastro.',
            'personas' => [],
            'assunto' => 'OficialData — {objetivo}',
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Vi no seu cadastro que você quer {objetivo} — consigo te mostrar esse caminho em 5 minutos, se fizer sentido. Posso te chamar hoje?",
        ],
        [
            'slug' => 'demonstracao',
            'titulo' => 'Convite para demonstração',
            'quando' => 'Quem respondeu e quer entender a plataforma inteira.',
            'personas' => [],
            'assunto' => 'OficialData — demonstração de 15 minutos',
            'texto' => "Olá, {primeiro_nome}! Consigo te mostrar a plataforma numa call de 15 minutos, com uma consulta real do seu dia a dia. Qual horário te atende melhor: manhã ou tarde?",
        ],
        [
            'slug' => 'sem-resposta',
            'titulo' => 'Retomada (sem resposta)',
            'quando' => 'Segunda tentativa depois de silêncio.',
            'personas' => [],
            'assunto' => 'OficialData — ainda posso ajudar?',
            'texto' => "Olá, {primeiro_nome}! Passando aqui de novo só para não te deixar sem resposta: se quiser, eu te ajudo a rodar a primeira consulta. Se não for o momento, é só me dizer que eu paro os contatos.",
        ],
        [
            'slug' => 'sem-primeira-consulta',
            'titulo' => 'Criou a conta e não usou',
            'quando' => 'Cadastro antigo que nunca chegou a rodar nada.',
            'personas' => [],
            'assunto' => 'OficialData — te ajudo com a primeira consulta?',
            'texto' => "Olá, {primeiro_nome}! Vi que sua conta no OficialData está criada mas ainda sem uso. Quer que eu rode com você a primeira consulta? Leva dois minutos e você já sai com o documento na mão.",
        ],
        [
            'slug' => 'escritorio',
            'titulo' => 'Escritório (equipe)',
            'quando' => 'Advogado ou contador com equipe.',
            'personas' => ['advogado', 'contador'],
            'assunto' => 'OficialData — contas para a equipe do escritório',
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Trabalhamos com escritórios que precisam das certidões e do acompanhamento processual no mesmo lugar, com a equipe toda na mesma conta. Faz sentido eu te mostrar como fica para o {empresa}?",
        ],
    ],

    /**
     * Origem do cadastro, do jeito que marketing lê. A coluna crua é `users.trial_source`, que só
     * existe quando o teste foi iniciado — por isso "sem registro" é uma resposta legítima e não
     * um defeito de dado.
     */
    'origens' => [
        'landing_signup' => 'Cadastro no site',
        'admin' => 'Criado pelo operador',
    ],
];
