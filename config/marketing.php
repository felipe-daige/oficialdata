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

    /**
     * 🔴 **Os de boas-vindas são por VERTICAL, e a ordem é o fallback.** `paraCliente()` percorre
     * esta lista na ordem, descarta o que a persona não serve e o que tem placeholder vazio, e
     * `$modelos[0]` é o que a tela usa — então específico primeiro, genérico depois, sem `if`
     * nenhum no código. Persona não listada (`empresa`, `outro`) e cadastro cru caem no genérico.
     *
     * 🔴 **Nenhum texto pergunta só por "consulta".** Até 2026-11-09 os seis modelos falavam
     * apenas em consulta ("qual consulta você mais faz", "o que você precisava consultar"), e a
     * maior parte do que se vende não é consulta: é acompanhamento de processo, prazo, vigilância,
     * matrícula, levantamento de bens, SPED e API. A segunda pergunta de cada abordagem pede a
     * FONTE/TRIBUNAL/CARTÓRIO que falta — é a entrada mais barata para descobrir cobertura
     * faltando, e é a mesma pergunta que o e-mail de boas-vindas faz.
     */
    'modelos' => [
        [
            'slug' => 'boas-vindas-advogado',
            'titulo' => 'Boas-vindas — advogado',
            'quando' => 'Primeiro contato de quem declarou advocacia no cadastro.',
            'personas' => ['advogado'],
            'assunto' => 'OficialData — o que mais consome seu tempo hoje?',
            // 🔴 Só `{primeiro_nome}` e `{agente}`: os dois sempre resolvem. Placeholder vazio
            // descarta o modelo inteiro, e aí a pessoa cairia no genérico sem ninguém perceber.
            'texto' => "Olá, {primeiro_nome}! Sou a Clara, assistente de IA do OficialData. Vi que você criou sua conta.\n\nO que mais consome seu tempo hoje: acompanhar processo e prazo, tirar certidão da parte contrária ou localizar bens para executar? Me diga também quais tribunais você mais usa.\n\nPode responder por aqui: sua resposta será analisada pela nossa equipe e uma pessoa vai continuar a conversa com você.",
        ],
        [
            'slug' => 'boas-vindas-imobiliaria',
            'titulo' => 'Boas-vindas — imobiliária',
            'quando' => 'Primeiro contato de quem declarou imobiliária ou corretagem.',
            'personas' => ['imobiliaria'],
            'assunto' => 'OficialData — o que você checa antes de fechar?',
            'texto' => "Olá, {primeiro_nome}! Sou a Clara, assistente de IA do OficialData. Vi que você criou sua conta.\n\nO que mais te trava hoje: checar o vendedor antes da escritura, levantar matrícula e inteiro teor do imóvel ou avaliar candidato à locação? Me diga também em quais cidades você trabalha.\n\nPode responder por aqui: sua resposta será analisada pela nossa equipe e uma pessoa vai continuar a conversa com você.",
        ],
        [
            'slug' => 'boas-vindas-contador',
            'titulo' => 'Boas-vindas — contador',
            'quando' => 'Primeiro contato de quem declarou contabilidade.',
            'personas' => ['contador'],
            'assunto' => 'OficialData — como é seu fechamento hoje?',
            'texto' => "Olá, {primeiro_nome}! Sou a Clara, assistente de IA do OficialData. Vi que você criou sua conta.\n\nO que pesa mais na sua rotina: regularidade e certidão de cliente, conferir nota contra a SEFAZ ou o fechamento a partir do SPED? Se tiver prefeitura ou estado que dá mais trabalho para emitir certidão, me diga qual.\n\nPode responder por aqui: sua resposta será analisada pela nossa equipe e uma pessoa vai continuar a conversa com você.",
        ],
        [
            'slug' => 'boas-vindas',
            'titulo' => 'Boas-vindas',
            'quando' => 'Primeiro contato, logo depois do cadastro. Vale para quem não declarou vertical.',
            'personas' => [],
            // 🔴 Este é o ÚLTIMO fallback: `personas` vazio e só os dois placeholders que nunca
            // faltam. Modelo com placeholder vazio é DESCARTADO inteiro — se este cair, o painel
            // abre calado. Usar `{perfil}` ou `{objetivo}` AQUI é o que não pode.
            //
            // "Posso ajudar em alguma coisa?" é pergunta de sim ou não: convida o "não, obrigado"
            // e não descobre nada. Duas perguntas abertas no lugar — o que precisa resolver e qual
            // fonte falta — que é o que decide se a plataforma serve para a pessoa.
            'assunto' => 'OficialData — o que você precisa resolver?',
            'texto' => "Olá, {primeiro_nome}! Sou a Clara, assistente de IA do OficialData. Vi que você criou sua conta.\n\nO que você precisa resolver primeiro: certidão de alguém, acompanhamento de processo, matrícula de imóvel, levantamento de bens ou dado fiscal? Se tiver tribunal ou cartório específico, me diga qual.\n\nPode responder por aqui: sua resposta será analisada pela nossa equipe e uma pessoa vai continuar a conversa com você.",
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
            // Perguntar QUAL caso, e não qual horário, faz a demonstração valer: chega pronta com
            // o problema da pessoa, e a resposta já é a descoberta que interessa. "Qual consulta
            // você mais faz" fechava isso nas consultas e deixava processo, imóvel e SPED fora.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Consigo te mostrar a plataforma em 15 minutos — e prefiro rodar um caso de verdade do seu dia a dia, não uma demonstração genérica.\n\nQual caso eu uso? Pode ser uma certidão, um processo para acompanhar, uma matrícula ou um arquivo fiscal. Já deixo pronto.",
        ],
        [
            'slug' => 'sem-resposta',
            'titulo' => 'Retomada (sem resposta)',
            'quando' => 'Segunda tentativa depois de silêncio.',
            'personas' => [],
            'assunto' => 'OficialData — ainda posso ajudar?',
            // A saída explícita fica: quem não quer ser procurado precisa de um jeito fácil de
            // dizer isso, e é o que separa retomada de insistência.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Passando de novo para não te deixar sem resposta.\n\nSe for útil, me diz o que você precisa — uma certidão, um processo para acompanhar, uma matrícula, um levantamento de bens — que eu faço o primeiro com você. Se não for o momento, é só dizer que eu paro os contatos.",
        ],
        [
            'slug' => 'sem-primeira-consulta',
            'titulo' => 'Criou a conta e não usou',
            'quando' => 'Cadastro antigo que nunca chegou a rodar nada.',
            'personas' => [],
            'assunto' => 'OficialData — te ajudo com o primeiro?',
            // Quem criou conta e não usou tem um motivo, e ele é a informação mais valiosa que
            // existe aqui — perguntar o que a pessoa precisava descobre o obstáculo em vez de
            // repetir a oferta que já não funcionou. E o obstáculo costuma ser fonte que falta,
            // por isso a pergunta não se limita a consulta.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Sua conta está criada mas ainda sem uso.\n\nO que você precisava resolver quando se cadastrou, e o que faltou aqui dentro? Se ainda fizer sentido, eu faço o primeiro com você — leva dois minutos e você sai com o documento na mão.",
        ],
        [
            'slug' => 'escritorio',
            'titulo' => 'Escritório (equipe)',
            'quando' => 'Advogado ou contador com equipe.',
            'personas' => ['advogado', 'contador'],
            'assunto' => 'OficialData — contas para a equipe do escritório',
            // Duas perguntas que decidem a proposta: como o escritório faz hoje, e de quantos
            // acessos precisa. "Faz sentido eu te mostrar?" só admitia sim ou não.
            'texto' => "Olá, {primeiro_nome}! Aqui é {agente}, do OficialData. Trabalhamos com escritórios que precisam de certidão, acompanhamento processual, prazo e levantamento de bens no mesmo lugar, com a equipe toda na mesma conta.\n\nComo o {empresa} faz isso hoje, e quantas pessoas precisariam de acesso?",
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
     * Boas-vindas automática no cadastro (18/11/2026), na voz da Clara. Substituiu o disparo em
     * lote do painel; o envio passa pelo `EnviarBoasVindasLeadJob` com os freios de `disparo`.
     * `ator_id` é quem fica registrado como autor no inbox (o serviço exige uma pessoa).
     */
    'boas_vindas' => [
        'ator_id' => (int) env('MARKETING_BOAS_VINDAS_ATOR_ID', 1),
    ],

    /**
     * Os quatro freios do disparo em lote de boas-vindas.
     *
     * 🔴 O número roda em **Baileys** (WhatsApp Web não-oficial) e é o número real do negócio:
     * rajada é o padrão que a Meta bane, e um ban leva junto o inbox inteiro. Nenhum destes
     * valores é enfeite.
     *
     * Onde cada um é aplicado, e por quê ali:
     *   intervalo_*      → era do disparo em lote (removido em 18/11/2026). Hoje a boas-vindas
     *                      sai uma por cadastro, já espaçada pela chegada das pessoas.
     *   janela_*         → `EnviarBoasVindasLeadJob`, em hora de **São Paulo**. Mensagem comercial
     *                      de madrugada é padrão de robô e ainda acorda quem recebe.
     *   teto_diario      → `EnviarBoasVindasLeadJob`. Conta abordagens por WhatsApp no DIA DE SP
     *                      (o dia do negócio vira à meia-noite de SP, não às 21h). O gatilho é a
     *                      rajada num dia, não o total do mês.
     *   teto_lote        → era do disparo em lote (removido em 18/11/2026); sem uso.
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
