<?php

/**
 * Vocabulário do painel de marketing.
 *
 * 🔴 Modelos de mensagem moram AQUI e não no código da tela: quem escreve a abordagem é a pessoa
 * de marketing, e trocar uma frase não pode exigir mexer em Blade. O WhatsApp sai pelo painel
 * INTERNO (`/app/whatsapp?lead=`), que grava bolha, ack e histórico — o texto chega no rascunho e
 * pode ser editado antes de enviar. Só o e-mail abre o aplicativo de quem clicou.
 *
 * ⚠️ `config/` é CACHEADO em produção: mudar uma frase aqui não vale até rodar `config:cache` nos
 * containers (e `queue:restart` logo depois, pela regra do projeto).
 *
 * As frases seguem três regras, todas aprendidas apanhando:
 *   1. Nada de pergunta de sim ou não — "posso ajudar em alguma coisa?" convida o "não, obrigado"
 *      e não descobre nada. Pergunta aberta sobre a ROTINA ou a FONTE que a pessoa precisa.
 *   2. Toda mensagem é assinada por gente (`{agente}`), nunca "aqui é do OficialData".
 *   3. Sem emoji, frase de gente, `{nome}` sem artigo.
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
            // Reconhece o que a pessoa disse e pergunta COMO ela resolve isso hoje: a resposta
            // diz se a plataforma encurta o caminho dela ou não, o que "posso te chamar hoje?"
            // nunca revelou.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Vi no seu cadastro que você quer {objetivo}.\n\nComo você resolve isso hoje? Dependendo do caminho, consigo te mostrar em 5 minutos como fica por aqui.",
        ],
        [
            'slug' => 'demonstracao',
            'titulo' => 'Convite para demonstração',
            'quando' => 'Quem respondeu e quer entender a plataforma inteira.',
            'personas' => [],
            'assunto' => 'OficialData — demonstração de 15 minutos',
            // Perguntar QUAL consulta, e não qual horário, faz a demonstração valer: chega pronta
            // com o caso da pessoa, e a resposta já é a descoberta que interessa.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Consigo te mostrar a plataforma em 15 minutos — e prefiro rodar uma consulta de verdade do seu dia a dia, não uma demonstração genérica.\n\nQual consulta você mais faz? Já deixo pronta.",
        ],
        [
            'slug' => 'sem-resposta',
            'titulo' => 'Retomada (sem resposta)',
            'quando' => 'Segunda tentativa depois de silêncio.',
            'personas' => [],
            'assunto' => 'OficialData — ainda posso ajudar?',
            // A saída explícita fica: quem não quer ser procurado precisa de um jeito fácil de
            // dizer isso, e é o que separa retomada de insistência.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Passando de novo para não te deixar sem resposta.\n\nSe for útil, me diz qual consulta você precisa fazer que eu rodo a primeira com você. Se não for o momento, é só dizer que eu paro os contatos.",
        ],
        [
            'slug' => 'sem-primeira-consulta',
            'titulo' => 'Criou a conta e não usou',
            'quando' => 'Cadastro antigo que nunca chegou a rodar nada.',
            'personas' => [],
            'assunto' => 'OficialData — te ajudo com a primeira consulta?',
            // Quem criou conta e não usou tem um motivo, e ele é a informação mais valiosa que
            // existe aqui — perguntar o que a pessoa precisava descobre o obstáculo em vez de
            // repetir a oferta que já não funcionou.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Sua conta está criada mas ainda sem uso.\n\nO que você precisava consultar quando se cadastrou? Se ainda fizer sentido, eu rodo a primeira com você — leva dois minutos e você sai com o documento na mão.",
        ],
        [
            'slug' => 'escritorio',
            'titulo' => 'Escritório (equipe)',
            'quando' => 'Advogado ou contador com equipe.',
            'personas' => ['advogado', 'contador'],
            'assunto' => 'OficialData — contas para a equipe do escritório',
            // Duas perguntas que decidem a proposta: como o escritório faz hoje, e de quantos
            // acessos precisa. "Faz sentido eu te mostrar?" só admitia sim ou não.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Trabalhamos com escritórios que precisam das certidões e do acompanhamento processual no mesmo lugar, com a equipe toda na mesma conta.\n\nComo o {empresa} faz isso hoje, e quantas pessoas precisariam de acesso?",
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

    /**
     * Os quatro freios do disparo em lote de boas-vindas.
     *
     * 🔴 O número roda em **Baileys** (WhatsApp Web não-oficial) e é o número real do negócio:
     * rajada é o padrão que a Meta bane, e um ban leva junto o inbox inteiro. Nenhum destes
     * valores é enfeite.
     *
     * Onde cada um é aplicado, e por quê ali:
     *   intervalo_*      → `DisparoBoasVindasService`, no `delay()` de cada job. Sorteado a cada
     *                      passo: cadência exata (sempre 30s) é assinatura de robô tanto quanto
     *                      mandar tudo junto.
     *   janela_*         → `EnviarBoasVindasLeadJob`, em hora de **São Paulo**. Mensagem comercial
     *                      de madrugada é padrão de robô e ainda acorda quem recebe.
     *   teto_diario      → `EnviarBoasVindasLeadJob`. Conta abordagens por WhatsApp no DIA DE SP
     *                      (o dia do negócio vira à meia-noite de SP, não às 21h). O gatilho é a
     *                      rajada num dia, não o total do mês.
     *   teto_lote        → `DisparoBoasVindasService`. Freio de futuro: hoje entram ~1,4 cadastros
     *                      por dia, mas um lote de mil por engano não pode depender de alguém
     *                      lembrar de não clicar.
     *
     * 🔴 Os três primeiros não bastam sozinhos: são 3 workers, e `delay()` agenda sem serializar.
     * Quem garante um envio por vez é o `WithoutOverlapping` do job — não tem valor aqui porque
     * não é número, é lock.
     *
     * ⚠️ `config/` é CACHEADO: mexer aqui só vale depois de `config:cache` + `queue:restart`.
     */
    'disparo' => [
        'intervalo_min' => (int) env('MARKETING_DISPARO_INTERVALO_MIN', 20),
        'intervalo_max' => (int) env('MARKETING_DISPARO_INTERVALO_MAX', 60),
        'janela_inicio' => (int) env('MARKETING_DISPARO_JANELA_INICIO', 8),
        'janela_fim' => (int) env('MARKETING_DISPARO_JANELA_FIM', 20),
        'teto_diario' => (int) env('MARKETING_DISPARO_TETO_DIARIO', 50),
        'teto_lote' => (int) env('MARKETING_DISPARO_TETO_LOTE', 50),
    ],

    /*
     * PDFs comerciais (`MateriaisComerciais`, 2026-10-27): raiz das pastas `propostas-api`,
     * `portfolio-comercial` e `catalogo`. Vazio = `storage/app`; o teste aponta para um temporário.
     */
    'materiais' => [
        'raiz' => env('MARKETING_MATERIAIS_RAIZ'),
    ],
];
