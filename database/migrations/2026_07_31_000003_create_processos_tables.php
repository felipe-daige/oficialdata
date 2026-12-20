<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acervo processual do usuário + trilha de movimentações — base do monitoramento de movimentações
 * (docs/produtos/monitoramento-processos/README.md).
 *
 * Separado de `consulta_resultados` de propósito: a consulta é um EVENTO (o que a fonte devolveu
 * naquele instante, com comprovante e cobrança), enquanto o processo é uma ENTIDADE que persiste
 * entre consultas e acumula histórico. Misturar os dois tornaria impossível o diff — que é a
 * feature inteira.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            // A parte a que o processo se liga, quando conhecida. NULLABLE porque o monitoramento
            // por NÚMERO não exige documento: `{"processo": "..."}` sozinho devolve 200 (provado
            // em smoke 2026-07-31), então existe processo sem participante/cliente associado.
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->onDelete('set null');
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->onDelete('set null');

            // Chave natural: só dígitos. O CNJ formatado é derivável, mas guardamos os dois porque
            // a origem devolve formatado e a busca do usuário chega das duas formas.
            $table->string('numero_cnj', 20);
            $table->string('numero_formatado', 30)->nullable();
            // Segmento `J.TR` do CNJ (ex.: '8.26' = TJSP). É por ele que o TribunalRouter resolve
            // qual Fonte atende o processo — ver Contracts\FonteProcessual.
            $table->string('tribunal', 8)->nullable();
            $table->unsignedTinyInteger('grau')->nullable();
            // Fonte que resolveu este processo. Guardada para reconsultar sem re-resolver o
            // roteamento e para auditar de onde veio o dado.
            $table->string('fonte_chave', 60)->nullable();

            $table->string('classe', 180)->nullable();
            $table->string('assunto', 180)->nullable();
            // Área do feito (Cível, Criminal, Fazenda Pública…). Vem preenchida em 100% do corpus e
            // é a única dimensão categórica confiável da fonte — vira coluna, e não `extras`,
            // porque é filtro do acervo (o criminalista não quer a execução fiscal na lista).
            // Guardada como a origem manda: mapa normalizador viraria dívida na expansão de
            // tribunais. Ver docs/verticais/advocacia/feats/area-e-controle.md.
            $table->string('area', 60)->nullable();
            $table->string('foro', 180)->nullable();
            $table->string('vara', 180)->nullable();
            $table->string('juiz', 180)->nullable();
            $table->decimal('valor_acao', 15, 2)->nullable();
            // Polos conforme a classe processual — o e-SAJ nomeia o campo de formas diferentes
            // (autor/reqte/reqdo/exectdo/indiciado/fiadterc) e manda null nos não aplicáveis.
            $table->jsonb('polos')->nullable();
            // Coleções que a MESMA chamada paga já traz e que seriam descartadas:
            // `peticoes_diversas` (preenchida em 147/147 processos, ~53 itens cada — é o histórico
            // profundo que a janela de 5 movimentações não dá), `audiencias`, `historico_classes`,
            // `apensos`.
            $table->jsonb('extras')->nullable();
            // Numerações alternativas do MESMO feito (`outros_numeros`): numeração física antiga,
            // número local do foro, às vezes o número em outro tribunal. Processo de 1995 vive na
            // pasta do escritório pela numeração física — sem isto, digitar o número da pasta não
            // acha o processo que está no acervo.
            $table->jsonb('numeros_alternativos')->nullable();
            // Desnormalização explícita para a BUSCA: os mesmos números só em dígitos, separados
            // por vírgula, para um `LIKE` direto. Casar dentro do jsonb exigiria
            // `jsonb_array_elements_text` + regexp por linha — caro e sem índice do mesmo jeito.
            $table->text('numeros_busca')->nullable();
            $table->timestamp('distribuicao_em')->nullable();

            $table->timestamp('primeira_vez_em')->nullable();
            // Última varredura em que a fonte DEVOLVEU este processo. Existe por causa da
            // paginação instável do e-SAJ (~6% de omissão por varredura, medido): processo ausente
            // numa passada NÃO é excluído — só fica com a data velha. A verdade é a união
            // acumulada entre varreduras, nunca uma varredura isolada.
            $table->timestamp('ultima_vez_visto_em')->nullable();
            $table->timestamp('ultima_verificacao_em')->nullable();

            // Lacuna: as 5 movimentações vieram TODAS inéditas, então não há âncora com o que já
            // se conhecia e pode ter caído uma 6ª pela janela. Datável — entre a última conhecida
            // e a mais antiga das novas. Não tem remédio (consultar por número também devolve 5),
            // só prevenção: encurtar o intervalo. Ver README §"Regra da lacuna".
            $table->boolean('possivel_lacuna')->default(false);
            $table->date('lacuna_de')->nullable();
            $table->date('lacuna_ate')->nullable();

            // --- Assinatura de monitoramento ---
            // Mora AQUI e não em tabela de assinatura à parte porque a unidade de cobrança é o
            // próprio processo (R$ 15/processo/mês): 1 processo = 1 linha = 1 assinatura. Uma
            // tabela de junção só acrescentaria join sem representar nada a mais.
            $table->boolean('monitorado')->default(false);
            $table->timestamp('monitorado_desde')->nullable();
            // Fim da última cobertura paga — MARCO D'ÁGUA da trava comercial, não histórico de
            // janelas. O que chegou até aqui foi comprado e já foi exibido, então continua aberto
            // depois de parar de monitorar; só o que vier DEPOIS volta a travar. Sem esta coluna,
            // desligar o monitoramento re-trancava meses de trilha já lidos dentro do cartão
            // "Assine para ver" — vender de novo o que já tinha sido entregue.
            $table->timestamp('monitorado_ate')->nullable();
            // Cadência ADAPTATIVA. Default 1 (diário) porque é requisito de correção, não de
            // preço: medido em 147 processos, 11% têm janela de 5 movimentações cobrindo menos de
            // 7 dias. Sobe até o teto quando o processo fica seco — nunca além, porque dormente
            // acorda e queima as 5 vagas em 2 dias.
            $table->unsignedSmallInteger('frequencia_dias')->default(1);
            // Período ESCOLHIDO pelo cliente. NULL = automático: o motor decide (diário quando há
            // movimentação, afrouxando até o teto quando o processo seca). Preenchido = o cliente
            // mandou, e o backoff automático não se aplica — respeitar a escolha é o ponto.
            $table->unsignedSmallInteger('frequencia_escolhida')->nullable();
            $table->timestamp('proxima_varredura_em')->nullable();
            // Até quando o mês já pago cobre. A cobrança é MENSAL por processo e independe de
            // quantas varreduras rodaram — a modulação de cadência é economia da casa, não
            // desconto do cliente.
            $table->timestamp('cobrado_ate')->nullable();
            $table->string('monitoramento_pausado_motivo', 20)->nullable(); // saldo | manual | cobertura

            // 🔴 DORMÊNCIA, não lixeira. Marcado quando o cadastro DONO (cliente ou participante)
            // é excluído e o processo perde a pasta em que era lido. O acervo o esconde, a
            // varredura o ignora (logo, PARA DE COBRAR) e reencontrá-lo numa busca nova o
            // ressuscita — ver `PersistenciaProcessos::gravarUm`.
            //
            // Não é `delete` por dois motivos medidos em 2026-09-07: (1) `processo_movimentacoes`
            // cascateia daqui, e são 7.287 movimentações que o cliente pagou varredura a varredura
            // para acumular — `firstOrNew` recriaria o processo VAZIO e cobraria de novo; (2) o
            // vínculo com a parte é `??=` (quem achou primeiro), então o mesmo CNJ pode interessar
            // a DOIS cadastros e apagar pelo dono nominal levaria junto o do outro.
            $table->timestamp('arquivado_em')->nullable();
            // O USUÁRIO tirou o processo do acervo (2026-10-20). Vem sempre junto de
            // `arquivado_em` — é a mesma dormência —, mas a busca passiva (documento, OAB,
            // vigilância) não o ressuscita: só o ato explícito pelo número. Sem esta marca o
            // homônimo excluído voltaria na próxima varredura da parte.
            $table->timestamp('excluido_em')->nullable();

            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'numero_cnj']);
            $table->index(['user_id', 'ultima_vez_visto_em']);
            $table->index(['user_id', 'participante_id']);
            // Filtro por área dentro do acervo do usuário.
            $table->index(['user_id', 'area']);
            // Acervo esconde arquivado por padrão (ArquivadoScope) — o filtro é do usuário.
            $table->index(['user_id', 'arquivado_em']);
            // Fila da varredura: o scheduler pega só o que venceu.
            $table->index(['monitorado', 'proxima_varredura_em']);
            // Fila da cobrança mensal.
            $table->index(['monitorado', 'cobrado_ate']);
        });

        Schema::create('processo_movimentacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('processos')->onDelete('cascade');
            $table->date('data');
            $table->text('texto');
            // sha1(data|texto normalizado). A idempotência é OBRIGATÓRIA, não otimização: com a
            // paginação instável o MESMO processo aparece duas vezes na mesma varredura (medido:
            // 5 dos 25 da página 2 também estavam na página 1).
            $table->string('hash', 40);
            // Classificação do filtro (CRITICO | RELEVANTE | RUIDO) — spec em
            // docs/produtos/monitoramento-processos/filtro-movimentacoes.md. Nullable enquanto o
            // classificador não roda (F2); o default de leitura é RELEVANTE (fail-open).
            $table->string('tier', 12)->nullable();
            // Prefixo normalizado do rótulo, chave da fila de triagem de rótulos desconhecidos.
            $table->string('rotulo', 160)->nullable();
            // Data de publicação extraída do texto (`Data da Publicação: dd/mm/aaaa`, presente em
            // 38 dos 350 movimentos do corpus). É FUTURA em relação à movimentação — permite
            // avisar antes de o prazo começar a correr.
            $table->date('prazo_inicio_em')->nullable();

            // Captura inicial e ampliação do histórico não são movimentações novas.
            $table->boolean('historica')->default(false);
            $table->timestamp('detectada_em')->nullable();
            $table->timestamp('notificada_em')->nullable();
            // Fila do aviso de VÉSPERA (um dia antes de `prazo_inicio_em`). Coluna separada de
            // `notificada_em` porque são dois avisos sobre a mesma linha em momentos diferentes: a
            // movimentação já foi notificada quando chegou, e o prazo dela só começa a correr dias
            // depois. Reusar a mesma marca faria um aviso engolir o outro.
            $table->timestamp('vespera_avisada_em')->nullable();
            $table->timestamps();

            // Duas movimentações idênticas no mesmo dia colapsam em uma. Perda mínima, aceita em
            // troca de nunca alertar duas vezes a mesma coisa.
            $table->unique(['processo_id', 'data', 'hash']);
            $table->index(['processo_id', 'data']);
            // Fila do notificador: o que foi detectado e ainda não avisado.
            $table->index(['notificada_em', 'tier']);
            // Fila da véspera: prazos que começam amanhã e ainda não foram avisados. O digest roda
            // sobre a instalação inteira todo dia — sem índice é varredura de tabela diária.
            //
            // Nome EXPLÍCITO: o gerado pelo Laravel daria exatamente 63 caracteres, que é o teto do
            // Postgres (NAMEDATALEN-1). Ficaria funcionando por sorte — renomear qualquer uma das
            // duas colunas para algo um caractere maior truncaria o nome em silêncio, e o banco
            // passaria a divergir da migration sem ninguém perceber.
            $table->index(['prazo_inicio_em', 'vespera_avisada_em'], 'proc_mov_vespera_index');
        });

        // Vínculo entre processos: apensos e apensamentos declarados pela fonte.
        //
        // Existe porque monitorar o principal e NÃO o apenso é cobertura falsa — o usuário paga
        // achando que está coberto, a decisão sai no apenso e o alerta nunca chega. A fonte conta
        // o vínculo de graça (`apensos` lista objetos, `apensado` traz UM número), e o corpus prova
        // que é recíproco: A lista B em `apensos` e B aponta A em `apensado`.
        //
        // Tabela própria, e não jsonb, porque o vínculo é CONSULTADO nos dois sentidos e precisa
        // ligar-se ao processo do acervo quando ele existe. Ver
        // docs/verticais/advocacia/feats/apensos-e-processos-ligados.md.
        Schema::create('processo_vinculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('processos')->onDelete('cascade');
            // Número do processo ligado, só dígitos. É a chave natural: o ligado pode NÃO estar no
            // acervo, e nesse caso não há id para apontar.
            $table->string('numero_cnj', 20);
            // `apenso` = o ligado está apensado a este · `apensado_a` = este está apensado ao ligado
            $table->string('tipo', 16);
            $table->string('classe', 180)->nullable();
            $table->text('motivo')->nullable();
            $table->date('vinculado_em')->nullable();
            // Preenchido quando o ligado TAMBÉM está no acervo do usuário — é o que transforma o
            // bloco "Processos ligados" em navegação e permite checar se ele está monitorado.
            $table->foreignId('processo_ligado_id')->nullable()->constrained('processos')->onDelete('set null');
            $table->timestamps();

            // Revarredura não pode duplicar vínculo.
            $table->unique(['processo_id', 'numero_cnj', 'tipo']);
            $table->index('processo_ligado_id');
        });

        // Trilha de ALTERAÇÕES CADASTRAIS do processo (vara, juiz, classe, valor da ação, polos).
        //
        // Existe porque a fonte devolve apenas o ESTADO ATUAL do processo: quando o feito muda de
        // vara ou troca de juiz, o campo é sobrescrito e a informação de que houve mudança some.
        // Sem esta tabela o `UPDATE` apaga a própria evidência — e mudança de competência ou de
        // valor da execução é fato processual, não metadado. A movimentação nem sempre narra isso
        // (o e-SAJ redistribui sem publicar movimento correspondente).
        //
        // Fica separada de `processo_movimentacoes` porque a natureza é outra: movimentação é ato
        // do tribunal com data própria; alteração é diff OBSERVADO por nós, datado pela varredura
        // que o viu. Misturar faria a data significar duas coisas diferentes na mesma coluna.
        Schema::create('processo_alteracoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('processos')->onDelete('cascade');
            // Nome da coluna de `processos` que mudou (classe, assunto, foro, vara, juiz,
            // valor_acao, polos). Rótulo de exibição vem de ProcessoAlteracao::ROTULOS.
            $table->string('campo', 40);
            $table->text('de')->nullable();
            $table->text('para')->nullable();
            // Quando a varredura VIU a mudança — não quando o tribunal a fez (que é inobservável
            // por esta via). A distinção está declarada na tela: "detectado em".
            $table->timestamp('detectada_em');
            // Fila de aviso: null = ainda não avisada. Mesmo contrato de `notificada_em` em
            // `processo_movimentacoes` — é o que impede o digest de repetir o que já saiu e o que
            // impede a alteração de ser reavaliada em toda varredura.
            $table->timestamp('notificada_em')->nullable();
            $table->timestamps();

            $table->index(['processo_id', 'detectada_em']);
            // Índice da fila do digest: varre "o que ainda não foi avisado" no acervo inteiro.
            $table->index('notificada_em');
        });

        // Fila de triagem + overrides de classificação. O seed de tiers vive em PHP
        // (ClassificadorMovimentacao) porque é regra de negócio; esta tabela guarda o que o admin
        // reclassificou e os rótulos que nenhum padrão reconheceu. É o que mantém a expansão de
        // tribunais desacoplada: vocabulário novo entra sozinho, sem deploy do monitoramento.
        Schema::create('movimentacao_rotulos', function (Blueprint $table) {
            $table->id();
            $table->string('rotulo', 160)->unique();
            $table->string('tier', 12);
            // triagem = decisão do admin (vence o seed) | desconhecido = aguardando classificação
            $table->string('origem', 16)->default('desconhecido');
            $table->text('exemplo_texto')->nullable();
            $table->unsignedInteger('visto_count')->default(0);
            $table->timestamp('primeiro_visto_em')->nullable();
            $table->timestamps();

            $table->index(['origem', 'visto_count']);
        });

        // Vigilância da PARTE: assinatura que procura processo NOVO contra um cliente/participante.
        //
        // Produto diferente do monitoramento de processo (que responde "o que aconteceu no processo
        // X?"). Aqui a pergunta é "entrou ação nova contra ela?" — que é o que gera revelia, porque
        // quem não sabe que o processo existe também não sabe que não foi avisado.
        //
        // Tabela própria, e não `monitoramento_assinaturas`: aquela é da vertical de regularidade
        // (tem `plano_id` e `fontes`), com outra cobrança e outro ciclo. Misturar produziria
        // assinatura que dois motores acham que é sua.
        //
        // Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
        Schema::create('vigilancias_parte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            // Alvo: um dos dois, nunca os dois. A chave canônica de parte no acervo é
            // `participante:12` / `cliente:5` (AcervoAgrupado::chaveParteSql).
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->onDelete('cascade');
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->onDelete('cascade');
            // Segmento `J.TR` vigiado. A cobertura NÃO é nacional (7 de 27 estaduais), então a
            // vigilância é por tribunal e o alcance é declarado no ato da compra.
            $table->string('tribunal', 8);
            $table->unsignedTinyInteger('grau')->default(1);
            $table->boolean('inclusa_plano')->default(false);
            // Contratos anteriores conservam a mensalidade; novos pagam cada consulta avulsa.
            $table->boolean('cobranca_por_verificacao')->default(false);
            $table->jsonb('tjmt_coleta')->nullable();
            $table->jsonb('certidao_estado')->nullable();
            $table->string('status', 16)->default('ativa');   // ativa | pausada | cancelada
            $table->unsignedSmallInteger('frequencia_dias')->default(1);
            // Teto de páginas por varredura. Página extra é chamada PAGA (R$ 0,50) e a relação
            // pode ter 40 páginas — sem teto, uma parte grande torraria o saldo em um dia.
            $table->unsignedSmallInteger('paginas_por_varredura')->default(1);
            // Rodízio: de qual página a próxima varredura começa. A relação NÃO é ordenada por
            // movimentação e a paginação é INSTÁVEL, então isto é amostragem declarada, não
            // enumeração garantida.
            $table->unsignedSmallInteger('proxima_pagina')->default(1);
            $table->unsignedSmallInteger('paginas_conhecidas')->nullable();
            $table->decimal('preco_mensal', 10, 2)->default(0);
            $table->timestamp('proxima_varredura_em')->nullable();
            $table->timestamp('ultima_varredura_em')->nullable();
            $table->timestamp('cobrado_ate')->nullable();
            $table->string('pausada_motivo', 24)->nullable();  // saldo | cobertura
            // Quantas varreduras já rodaram nesta vigilância. Existe para o relatório periódico
            // poder dizer o NÚMERO REAL de verificações — o produto, funcionando, fica calado, e
            // um cliente que passa meses sem alerta cancela achando que não serve. Estimar o
            // número (dias ÷ frequência) seria apresentar cálculo como fato, que é exatamente o
            // que esta feature não faz. docs/verticais/advocacia/feats/vigilancia-da-parte.md
            $table->unsignedInteger('varreduras_total')->default(0);
            $table->timestamps();

            // Uma vigilância por (parte, tribunal, grau): assinar duas vezes o mesmo alvo cobraria
            // dobrado pela mesma chamada.
            $table->unique(['user_id', 'participante_id', 'tribunal', 'grau'], 'vigilancia_participante_unica');
            $table->unique(['user_id', 'cliente_id', 'tribunal', 'grau'], 'vigilancia_cliente_unica');
            // Fila da varredura.
            $table->index(['status', 'proxima_varredura_em']);
        });

        // Monitoramento por OAB (F3) — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md
        Schema::create('oabs_monitoradas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('numero', 10);
            $table->string('uf', 2);
            $table->string('complemento', 1)->default('');
            $table->string('titular_nome')->nullable();
            $table->jsonb('estados')->nullable();
            $table->jsonb('estados_sugeridos')->nullable();
            $table->string('status', 20)->default('ativa');
            $table->timestamp('backfill_concluido_em')->nullable();
            $table->timestamp('ultima_varredura_em')->nullable();
            $table->timestamp('carteira_buscada_em')->nullable();
            $table->jsonb('carteira_tjgo')->nullable();
            $table->jsonb('carteira_tjmt')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'numero', 'uf', 'complemento'], 'oabs_monitoradas_inscricao_unique');
        });

        Schema::create('oab_processos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oab_monitorada_id')->constrained('oabs_monitoradas')->onDelete('cascade');
            $table->foreignId('processo_id')->constrained('processos')->onDelete('cascade');
            $table->string('origem', 10); // djen | tribunal | ambos
            $table->timestamp('primeira_vez_em')->nullable();
            $table->timestamps();
            $table->unique(['oab_monitorada_id', 'processo_id']);
        });

        Schema::create('djen_comunicacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oab_monitorada_id')->constrained('oabs_monitoradas')->onDelete('cascade');
            $table->foreignId('processo_id')->nullable()->constrained('processos')->onDelete('set null');
            $table->unsignedBigInteger('djen_id');
            $table->date('data_disponibilizacao');
            $table->string('sigla_tribunal', 20)->nullable();
            $table->string('tipo', 60)->nullable();
            $table->string('orgao')->nullable();
            $table->text('texto')->nullable();
            $table->string('link', 1000)->nullable();
            $table->string('status', 2)->default('P');
            $table->timestamp('cancelada_em')->nullable();
            $table->string('motivo_cancelamento', 500)->nullable();
            $table->timestamps();
            $table->unique(['oab_monitorada_id', 'djen_id']);
            $table->index(['oab_monitorada_id', 'data_disponibilizacao']);
        });

        /*
         * Índice da LISTA DE DISTRIBUIÇÃO pública do eproc (2026-10-02). No TJSP o eproc não tem busca
         * pública por parte — só por número —, mas a lista do dia traz todo processo distribuído com
         * as partes POR NOME (sem CPF/CNPJ). Coletada todo dia, ela é o que permite achar processo novo
         * do eproc do TJSP para um cliente. Doc: docs/produtos/monitoramento-processos/eproc-distribuicao-tjsp.md
         */
        Schema::create('eproc_distribuicoes', function (Blueprint $table) {
            $table->id();
            $table->string('tribunal', 5);          // segmento CNJ (`8.26`)
            $table->unsignedTinyInteger('grau');
            $table->string('numero_cnj', 20);       // só dígitos
            $table->string('classe')->nullable();
            $table->string('assunto')->nullable();
            $table->string('localidade')->nullable();
            $table->string('orgao')->nullable();
            $table->timestamp('distribuido_em')->nullable();
            $table->date('dia_lista');               // o dia da lista que o trouxe
            $table->timestamps();
            $table->unique(['tribunal', 'grau', 'numero_cnj']);
            $table->index(['tribunal', 'dia_lista']);
        });

        Schema::create('eproc_distribuicao_partes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eproc_distribuicao_id')->constrained('eproc_distribuicoes')->onDelete('cascade');
            $table->string('polo', 10);             // ativo · passivo
            $table->string('papel', 80)->nullable(); // AUTOR, RÉU, EXEQUENTE…
            $table->string('nome');
            $table->string('nome_normalizado');     // `App\Support\NomeParte::normalizar()`
            $table->index('nome_normalizado');
            $table->index('eproc_distribuicao_id');
        });

        $this->prepararDescobertaTjsp();
        $this->prepararRadarDistribuicao();
        $this->prepararBaseEprocDistribuicao();
        $this->prepararExecucoesMonitoramento();
        $this->prepararEncerramentosMonitoramento();
        $this->prepararPastasProcessos();
        $this->prepararPrepagoProcessos();
        $this->prepararColagensProcessos();
        $this->prepararAvisosPersonalizados();
        $this->prepararEstudioProcessos();
    }

    /**
     * Base EF do eproc do TJSP (execução fiscal e Fazenda Pública), que publica a Lista de
     * Distribuição em host próprio (`consulta_1gef`) — 2026-10-20. `base` = '' na lista principal de
     * cada grau, 'EF' na de execução fiscal; a contagem do dia é por base. Default constante: no
     * PostgreSQL o ADD COLUMN não reescreve a tabela. Delta aditivo, aplicado em prod à mão.
     * Ledger instalado depois deste delta precisa rodá-lo de novo; sem a coluna, o coletor grava
     * ledger só da lista principal.
     */
    public function prepararBaseEprocDistribuicao(): void
    {
        if (! Schema::hasColumn('eproc_distribuicoes', 'base')) {
            Schema::table('eproc_distribuicoes', fn (Blueprint $table) => $table->string('base', 4)->default(''));
        }

        if (Schema::hasTable('eproc_distribuicao_coletas') && ! Schema::hasColumn('eproc_distribuicao_coletas', 'base')) {
            Schema::table('eproc_distribuicao_coletas', function (Blueprint $table) {
                $table->string('base', 4)->default('');
                $table->dropUnique(['tribunal', 'grau', 'dia']);
                $table->unique(['tribunal', 'grau', 'base', 'dia']);
            });
        }
    }

    /**
     * Radar de distribuição (2026-10-19): processo NOVO do índice acima por tema (classe/assunto) e
     * região (localidade/órgão), sem parte conhecida. Delta aditivo, aplicado em prod à mão.
     * Doc: docs/produtos/radar-distribuicao/README.md
     */
    public function prepararRadarDistribuicao(): void
    {
        if (! Schema::hasTable('radares_distribuicao')) {
            Schema::create('radares_distribuicao', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('nome', 120);
                $table->string('tribunal', 5)->default('8.26');
                $table->jsonb('classes');                 // obrigatório: o tema
                $table->jsonb('assuntos')->nullable();
                $table->jsonb('localidades')->nullable(); // vazio = o estado todo
                $table->string('orgao_contem', 120)->nullable();
                $table->jsonb('graus');
                $table->boolean('ativo')->default(true);
                $table->timestamp('desde');               // só avisa o distribuído depois disto
                $table->timestamp('ultima_varredura_em')->nullable();
                $table->timestamps();
                $table->index(['ativo', 'tribunal']);
                $table->index('user_id');
            });
        }

        if (! Schema::hasTable('radar_distribuicao_achados')) {
            Schema::create('radar_distribuicao_achados', function (Blueprint $table) {
                $table->id();
                $table->foreignId('radar_id')->constrained('radares_distribuicao')->onDelete('cascade');
                $table->foreignId('eproc_distribuicao_id')->constrained('eproc_distribuicoes')->onDelete('cascade');
                $table->timestamp('achado_em');
                $table->timestamp('notificado_em')->nullable();
                $table->unique(['radar_id', 'eproc_distribuicao_id']);
            });
        }
    }

    /** Delta aditivo para instalações existentes; aplicado somente após inspeção pelo operador. */
    public function prepararDescobertaTjsp(): void
    {
        if (! Schema::hasTable('eproc_distribuicao_coletas')) {
            Schema::create('eproc_distribuicao_coletas', function (Blueprint $table) {
                $table->id();
                $table->string('tribunal', 5)->default('8.26');
                $table->unsignedTinyInteger('grau');
                $table->date('dia');
                $table->string('status', 24)->default('prevista');
                $table->unsignedInteger('tentativas')->default(0);
                $table->unsignedInteger('total_declarado')->nullable();
                $table->unsignedInteger('total_gravado')->nullable();
                $table->unsignedInteger('partes_gravadas')->nullable();
                $table->string('sha256', 64)->nullable();
                $table->text('motivo')->nullable();
                $table->timestamp('iniciada_em')->nullable();
                $table->timestamp('finalizada_em')->nullable();
                $table->timestamp('ultima_completa_em')->nullable();
                $table->timestamps();
                $table->unique(['tribunal', 'grau', 'dia']);
            });
        }
        foreach (['inicio_vigilancia_em', 'tjsp_ultima_tentativa_em', 'tjsp_ultima_valida_em', 'tjsp_ultima_completa_em'] as $coluna) {
            if (! Schema::hasColumn('vigilancias_parte', $coluna)) {
                Schema::table('vigilancias_parte', fn (Blueprint $table) => $table->timestamp($coluna)->nullable());
            }
        }

        if (! Schema::hasTable('vigilancia_execucoes')) {
            Schema::create('vigilancia_execucoes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vigilancia_id')->constrained('vigilancias_parte')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('documento', 20);
                $table->string('status', 32)->default('pendente');
                $table->timestamp('iniciada_em');
                $table->timestamp('finalizada_em')->nullable();
                $table->jsonb('acervos');
                $table->timestamps();
                $table->index(['vigilancia_id', 'finalizada_em']);
            });
        }

        // `processo_vinculos` liga dois processos (apensos), não processo × documento.
        if (! Schema::hasTable('processo_documentos')) {
            Schema::create('processo_documentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('processo_id')->constrained('processos')->onDelete('cascade');
                $table->string('documento', 20);
                $table->string('identidade', 24)->default('pendente');
                $table->string('papel', 80)->nullable();
                $table->jsonb('evidencias');
                $table->timestamp('primeira_deteccao_em');
                $table->timestamp('ultima_deteccao_em');
                $table->timestamps();
                $table->unique(['processo_id', 'documento']);
                $table->index(['user_id', 'documento']);
            });
        }

        if (! Schema::hasTable('vigilancia_descobertas')) {
            Schema::create('vigilancia_descobertas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('execucao_id')->constrained('vigilancia_execucoes')->onDelete('cascade');
                $table->foreignId('processo_documento_id')->constrained('processo_documentos')->onDelete('cascade');
                $table->string('acervo', 40);
                $table->unsignedTinyInteger('grau');
                $table->boolean('linha_de_base');
                $table->string('evento', 32);
                $table->jsonb('evidencia');
                $table->timestamp('detectada_em');
                $table->timestamp('alertada_em')->nullable();
                $table->timestamps();
                $table->unique(['execucao_id', 'processo_documento_id', 'acervo'], 'descoberta_execucao_documento_acervo');
            });
        }
    }

    /**
     * Uma linha por execução do monitoramento de processo, da vigilância de parte e da varredura de
     * OAB — `RegistroExecucaoMonitoramento`. Nenhum dos três nasce como `consulta_lotes`, então a
     * trilha admin e a ficha do usuário não os enxergavam (20/10/2026).
     *
     * `alvo_id` sem chave estrangeira: aponta `processos`, `vigilancias_parte` ou `oabs_monitoradas`
     * conforme o `tipo`, e o registro sobrevive à exclusão do alvo (`alvo_rotulo` guarda o nome).
     * `created_at` sem default do banco: o banco carimba em São Paulo, a convenção é UTC.
     */
    public function prepararExecucoesMonitoramento(): void
    {
        if (! Schema::hasTable('monitoramento_execucoes')) {
            Schema::create('monitoramento_execucoes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('tipo', 16);
                $table->unsignedBigInteger('alvo_id');
                $table->string('alvo_rotulo', 255)->nullable();
                $table->string('fonte_chave', 100)->nullable();
                $table->string('desfecho', 32);
                $table->unsignedInteger('novidades')->default(0);
                $table->jsonb('detalhes')->nullable();
                $table->timestamp('created_at');
                $table->index(['user_id', 'created_at']);
                $table->index(['tipo', 'alvo_id']);
                $table->index('created_at');
            });
        }

        // Dinheiro da verificação (20/10/2026, delta aditivo aplicado em prod à mão). `valor_cobrado`
        // nulo = nenhuma cobrança anotada (registro anterior, ou o débito expirou antes da leitura);
        // zero é cobrança real de R$ 0 e `cobranca` diz por quê (franquia, mensalidade, plano...).
        if (! Schema::hasColumn('monitoramento_execucoes', 'valor_cobrado')) {
            Schema::table('monitoramento_execucoes', function (Blueprint $table) {
                $table->decimal('valor_cobrado', 10, 2)->nullable();
                $table->decimal('valor_estornado', 10, 2)->default(0);
                $table->string('cobranca', 24)->nullable();
            });
        }

        // Tempo e custo da verificação (21/10/2026, delta aplicado em prod à mão). Nulo = não medido:
        // linha anterior, ou verificação que não chegou a chamar a origem. O custo vem do ledger
        // `provedor_custos` medido durante a chamada (`RegistroCustoProvedor::medir`); numa consulta
        // que cobre o grupo por documento, rateado entre os processos.
        if (! Schema::hasColumn('monitoramento_execucoes', 'duracao_ms')) {
            Schema::table('monitoramento_execucoes', function (Blueprint $table) {
                $table->unsignedInteger('duracao_ms')->nullable();
                $table->decimal('custo_provedor', 10, 4)->nullable();
            });
        }
    }

    /**
     * Quando um monitoramento de OAB ou de parte acabou (20/10/2026, delta aplicado em prod à mão).
     * A OAB removida é APAGADA e a vigilância cancelada não guarda a hora: sem esta linha a trilha
     * admin não dizia nem que acabou, nem quando. Processo não precisa — `monitorado_ate` fica na
     * própria linha. `alvo_id` sem FK, como em `monitoramento_execucoes`: o alvo pode não existir.
     */
    public function prepararEncerramentosMonitoramento(): void
    {
        if (! Schema::hasTable('monitoramento_encerramentos')) {
            Schema::create('monitoramento_encerramentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('tipo', 16);
                $table->unsignedBigInteger('alvo_id');
                $table->string('alvo_rotulo', 255)->nullable();
                $table->timestamp('iniciado_em')->nullable();
                $table->timestamp('encerrado_em');
                $table->unsignedBigInteger('encerrado_por')->nullable();
                $table->index(['tipo', 'alvo_id']);
            });
        }
    }

    /**
     * Colagem de CNJ confirmada (24/10/2026): o retrato de UMA confirmação do lote colado, para a
     * tela de acompanhamento (`/app/processos/listas/{id}`) continuar contando o que houve dias
     * depois. Existe porque a lista colada sumia com a resposta do confirmar (números com erro,
     * tribunal não atendido e falhas ao ativar só viviam no navegador) e porque uma pasta recebe
     * várias colagens (mesmo nome = mesma pasta). `itens` guarda cada número com a situação que
     * a confirmação lhe deu; o desfecho da busca vem de `monitoramento_execucoes`. `pasta_id`
     * fica nulo se a pasta for excluída (`pasta_nome` preserva o nome); `criado_por` é o ator.
     * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
     */
    public function prepararColagensProcessos(): void
    {
        if (! Schema::hasTable('processo_colagens')) {
            Schema::create('processo_colagens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->unsignedBigInteger('criado_por')->nullable();
                $table->foreignId('pasta_id')->nullable()->constrained('processo_pastas')->nullOnDelete();
                $table->string('pasta_nome', 120);
                $table->jsonb('itens');
                $table->decimal('cobrado', 12, 2)->default(0);
                $table->timestamp('confirmada_em');
                $table->timestamps();
                $table->index(['user_id', 'pasta_id']);
            });
        }
    }

    /** Renomeia a estrutura existente sem recriar tabelas, copiar ou apagar registros. */
    public function migrarNomesPastasProcessos(): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () {
            \Illuminate\Support\Facades\DB::statement("SET LOCAL lock_timeout = '5s'");
            $tabelas = ['processo_gavetas' => 'processo_pastas', 'processo_gaveta_itens' => 'processo_pasta_itens'];
            foreach ($tabelas as $antiga => $nova) {
                if (Schema::hasTable($antiga) && Schema::hasTable($nova)) {
                    throw new \RuntimeException("As tabelas {$antiga} e {$nova} coexistem; migração interrompida sem alterar dados.");
                }
            }
            foreach ($tabelas as $antiga => $nova) {
                if (Schema::hasTable($antiga)) {
                    Schema::rename($antiga, $nova);
                }
            }
            foreach (['processo_pasta_itens', 'processo_colagens'] as $tabela) {
                foreach (['gaveta_id' => 'pasta_id', 'gaveta_nome' => 'pasta_nome'] as $antiga => $nova) {
                    if (Schema::hasColumn($tabela, $antiga)) {
                        if (Schema::hasColumn($tabela, $nova)) {
                            throw new \RuntimeException("Colunas conflitantes em {$tabela}; migração revertida.");
                        }
                        Schema::table($tabela, fn (Blueprint $table) => $table->renameColumn($antiga, $nova));
                    }
                }
            }
            // PostgreSQL preserva FKs e índices ao renomear tabelas/colunas. Seus nomes também
            // migram, inclusive os índices associados automaticamente às constraints.
            $db = \Illuminate\Support\Facades\DB::getFacadeRoot();
            $quote = fn (string $nome) => $db->getQueryGrammar()->wrap($nome);
            foreach ($db->select("SELECT c.relname AS tabela, con.conname AS nome FROM pg_constraint con JOIN pg_class c ON c.oid = con.conrelid JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = current_schema() AND c.relname IN ('processo_pastas', 'processo_pasta_itens', 'processo_colagens') AND con.conname LIKE '%gaveta%'") as $item) {
                $db->statement('ALTER TABLE '.$quote($item->tabela).' RENAME CONSTRAINT '.$quote($item->nome).' TO '.$quote(str_replace('gaveta', 'pasta', $item->nome)));
            }
            foreach ($db->select("SELECT indexname AS nome FROM pg_indexes WHERE schemaname = current_schema() AND tablename IN ('processo_pastas', 'processo_pasta_itens', 'processo_colagens') AND indexname LIKE '%gaveta%'") as $item) {
                $db->statement('ALTER INDEX '.$quote($item->nome).' RENAME TO '.$quote(str_replace('gaveta', 'pasta', $item->nome)));
            }
            foreach ($db->select("SELECT sequencename AS nome FROM pg_sequences WHERE schemaname = current_schema() AND sequencename = 'processo_gavetas_id_seq'") as $item) {
                $db->statement('ALTER SEQUENCE '.$quote($item->nome).' RENAME TO '.$quote(str_replace('gaveta', 'pasta', $item->nome)));
            }
        });
    }

    /**
     * Pasta de processos: organização do acervo, nunca posse nem cobrança. Um processo pode
     * estar em várias; excluir a pasta solta os vínculos, preservando processo e monitoramento.
     * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
     */
    public function prepararPastasProcessos(): void
    {
        if (! Schema::hasTable('processo_pastas')) {
            Schema::create('processo_pastas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('nome', 120);
                $table->unsignedBigInteger('criado_por')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'nome']);
            });
        }

        if (! Schema::hasTable('processo_pasta_itens')) {
            Schema::create('processo_pasta_itens', function (Blueprint $table) {
                $table->foreignId('pasta_id')->constrained('processo_pastas')->onDelete('cascade');
                $table->foreignId('processo_id')->constrained('processos')->onDelete('cascade');
                $table->timestamp('created_at')->nullable();
                $table->unique(['pasta_id', 'processo_id']);
                $table->index('processo_id');
            });
        }
    }

    /**
     * Verificação PRÉ-PAGA do lote colado de CNJ (21/10/2026, delta aplicado em prod à mão antes do
     * código). A confirmação do lote debita a primeira verificação de cada processo no pedido e grava
     * aqui o que cobrou; quem lê depois (o job do lote, o scheduler ou o `VarrerProcessosJob`) passa
     * por `CobrancaMonitoramento::cobrarProcesso`, que consome este valor sob o lock da linha em vez
     * de debitar de novo. Mora no BANCO, não no cache, porque a marca de cache não sobrevivia a um
     * `cache:clear` e a cobrança não a lia: o scheduler cobrava a mesma leitura duas vezes.
     * `prepago_valor` nulo = nada pago à espera; zero é pré-pago real de R$ 0 (franquia), que ainda
     * precisa ser lido. `prepago_mensalidade` diz se o valor abriu o mês do plano de mensalidade, para
     * a devolução também reabrir o período. Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
     */
    public function prepararPrepagoProcessos(): void
    {
        if (! Schema::hasColumn('processos', 'prepago_valor')) {
            Schema::table('processos', fn (Blueprint $table) => $table->decimal('prepago_valor', 10, 2)->nullable());
        }

        if (! Schema::hasColumn('processos', 'prepago_mensalidade')) {
            Schema::table('processos', fn (Blueprint $table) => $table->boolean('prepago_mensalidade')->nullable());
        }
    }

    /** Delta independente: não instala nem ativa o motor TJSP. */
    public function prepararCobrancaVigilanciaPorVerificacao(): void
    {
        if (! Schema::hasColumn('vigilancias_parte', 'cobranca_por_verificacao')) {
            Schema::table('vigilancias_parte', fn (Blueprint $table) => $table->boolean('cobranca_por_verificacao')->default(false));
        }
    }

    /** Checkpoints do TJMT; delta aditivo independente dos demais motores. */
    public function prepararColetasTjmt(): void
    {
        foreach (['oabs_monitoradas' => 'carteira_tjmt', 'vigilancias_parte' => 'tjmt_coleta'] as $tabela => $coluna) {
            if (! Schema::hasColumn($tabela, $coluna)) {
                Schema::table($tabela, fn (Blueprint $table) => $table->jsonb($coluna)->nullable());
            }
        }
    }

    /** Delta aditivo do estado da CEAT, independente dos motores processuais. */
    public function prepararCertidaoVigilancia(): void
    {
        if (! Schema::hasColumn('vigilancias_parte', 'certidao_estado')) {
            Schema::table('vigilancias_parte', fn (Blueprint $table) => $table->jsonb('certidao_estado')->nullable());
        }
    }

    /** Delta aditivo: regras pessoais e entrega por canal, sem ativar envios existentes. */
    public function prepararAvisosPersonalizados(): void
    {
        if (! Schema::hasTable('processo_aviso_preferencias')) {
            Schema::create('processo_aviso_preferencias', function (Blueprint $table) {
                $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
                $table->boolean('ativo')->default(false);
                $table->boolean('whatsapp_optin')->default(false);
                $table->string('diario_hora', 5)->default('18:00');
                $table->string('silencio_inicio', 5)->nullable();
                $table->string('silencio_fim', 5)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('processo_aviso_regras')) {
            Schema::create('processo_aviso_regras', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('escopo', 12); // padrao | processo | cliente | pasta
                $table->unsignedBigInteger('escopo_id')->default(0); // 0 apenas no padrão
                $table->string('categoria', 32);
                $table->string('canal', 12);
                $table->string('frequencia', 12); // imediato | diario | semanal | desligado
                $table->timestamps();
                $table->unique(['user_id', 'escopo', 'escopo_id', 'categoria', 'canal'], 'proc_aviso_regra_unica');
            });
        }
        if (! Schema::hasTable('processo_aviso_eventos')) {
            Schema::create('processo_aviso_eventos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
                $table->string('origem_tipo', 16); // movimentacao | alteracao
                $table->unsignedBigInteger('origem_id');
                $table->foreignId('alerta_id')->nullable()->constrained('alertas')->nullOnDelete();
                $table->string('categoria', 32);
                $table->string('tier', 12);
                $table->timestamp('detectado_em');
                $table->timestamps();
                $table->unique(['processo_id', 'origem_tipo', 'origem_id'], 'proc_aviso_evento_unico');
            });
        }
        if (! Schema::hasTable('processo_aviso_entregas')) {
            Schema::create('processo_aviso_entregas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('evento_id')->constrained('processo_aviso_eventos')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('canal', 12);
                $table->string('frequencia', 12);
                $table->string('estado', 20); // pendente | enfileirado | aceito | falhou | indisponivel | suprimido
                $table->timestamp('disponivel_em')->nullable();
                $table->timestamp('enfileirado_em')->nullable();
                $table->timestamp('aceito_em')->nullable();
                $table->unsignedSmallInteger('tentativas')->default(0);
                $table->string('erro', 160)->nullable();
                $table->string('grupo_chave', 64)->nullable();
                $table->jsonb('regra_aplicada')->nullable();
                $table->timestamps();
                $table->unique(['evento_id', 'user_id', 'canal'], 'proc_aviso_entrega_unica');
                $table->index(['estado', 'disponivel_em']);
                $table->index(['user_id', 'canal', 'created_at']);
                $table->index(['grupo_chave', 'estado']);
            });
        }
    }

    /** Delta aditivo do Estúdio. A conta é sempre a do processo, inclusive nas escritas. */
    public function prepararEstudioProcessos(): void
    {
        if (! Schema::hasColumn('processo_pastas', 'cor')) {
            Schema::table('processo_pastas', fn (Blueprint $table) => $table->smallInteger('cor')->default(0));
        }

        if (! Schema::hasTable('processo_estudio_marcas')) {
            Schema::create('processo_estudio_marcas', function (Blueprint $table) {
                $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
                // "processo", "m:<movimentação>" ou "d:<id nacional da publicação>".
                $table->string('alvo', 40);
                $table->boolean('lido')->nullable();
                $table->boolean('favorito')->default(false);
                $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->primary(['processo_id', 'alvo']);
            });
        }

        if (! Schema::hasTable('processo_estudio_anotacoes')) {
            Schema::create('processo_estudio_anotacoes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
                $table->string('ato', 40)->nullable();
                $table->text('texto');
                $table->boolean('fixada')->default(false);
                $table->timestamps();
                $table->index(['processo_id', 'ato']);
            });
        }

        if (! Schema::hasTable('processo_estudio_compromissos')) {
            Schema::create('processo_estudio_compromissos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
                $table->string('ato', 40)->nullable();
                $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('titulo', 110);
                $table->string('tipo', 16);
                $table->date('data');
                $table->time('hora');
                $table->text('observacoes')->nullable();
                $table->boolean('concluido')->default(false);
                $table->timestamps();
                $table->index(['processo_id', 'data']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('processo_estudio_compromissos');
        Schema::dropIfExists('processo_estudio_anotacoes');
        Schema::dropIfExists('processo_estudio_marcas');
        Schema::dropIfExists('processo_aviso_entregas');
        Schema::dropIfExists('processo_aviso_eventos');
        Schema::dropIfExists('processo_aviso_regras');
        Schema::dropIfExists('processo_aviso_preferencias');
        Schema::dropIfExists('processo_colagens'); // aponta para processo_pastas: sai antes dela
        Schema::dropIfExists('processo_pasta_itens');
        Schema::dropIfExists('processo_pastas');
        Schema::dropIfExists('monitoramento_encerramentos');
        Schema::dropIfExists('monitoramento_execucoes');
        Schema::dropIfExists('radar_distribuicao_achados');
        Schema::dropIfExists('radares_distribuicao');
        Schema::dropIfExists('eproc_distribuicao_coletas');
        Schema::dropIfExists('vigilancia_descobertas');
        Schema::dropIfExists('processo_documentos');
        Schema::dropIfExists('vigilancia_execucoes');
        Schema::dropIfExists('eproc_distribuicao_partes');
        Schema::dropIfExists('eproc_distribuicoes');
        Schema::dropIfExists('djen_comunicacoes');
        Schema::dropIfExists('oab_processos');
        Schema::dropIfExists('oabs_monitoradas');
        Schema::dropIfExists('vigilancias_parte');
        Schema::dropIfExists('movimentacao_rotulos');
        Schema::dropIfExists('processo_alteracoes');
        Schema::dropIfExists('processo_vinculos');
        Schema::dropIfExists('processo_movimentacoes');
        Schema::dropIfExists('processos');
    }
};
