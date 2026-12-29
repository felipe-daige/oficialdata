<?php

namespace App\Services\Consultas\Persistencia;

use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Support\Documento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PersistenciaCnpj
{
    /**
     * Preço de VENDA de cada fonte deste alvo (`ProcessarConsultaJob::$precosVenda`), para gravar
     * em `_fontes_meta.<chave>.preco` o que o cliente pagou por aquela fonte. `null` = lote de
     * plano, que não tem preço por fonte.
     *
     * @var array<string, float>|null
     */
    private ?array $precosVenda = null;

    /** @param  array<string, float>|null  $precos */
    public function comPrecosVenda(?array $precos): void
    {
        $this->precosVenda = $precos;
    }

    /**
     * Início de cada chamada de fonte, por lote · alvo · chave. O `gravar` seguinte da mesma
     * fonte consome a marca e grava `_fontes_meta.<chave>.inicio` + `duracao_ms` (inclui throttle
     * e retry, que é o que o cliente espera). Chave com o alvo inteiro: o objeto pode viver entre
     * jobs no worker, e uma marca órfã nunca pode virar a duração de outro alvo.
     *
     * Felipe, 11/11/2026: medir sempre quanto demora cada etapa e o total.
     *
     * @var array<string, Carbon>
     */
    private array $inicios = [];

    /** @var array<string, string> quem executou a chamada, pela mesma marca de `$inicios` */
    private array $provedores = [];

    /** O provedor fica gravado com a hora: a configuração dele pode mudar depois da busca. */
    public function iniciarFonte(int $loteId, string $alvoTipo, int $alvoId, string $chave, ?string $provedor = null): void
    {
        if ($provedor !== null) {
            $this->provedores["{$loteId}:{$alvoTipo}:{$alvoId}:{$chave}"] = $provedor;
        }
        $this->inicios["{$loteId}:{$alvoTipo}:{$alvoId}:{$chave}"] = now();
    }

    /**
     * A linha de resultado do alvo no lote — e a IDENTIDADE dele gravada por valor.
     *
     * 🔴 `alvo_tipo`/`alvo_documento` não são redundância da FK. Desde 2026-09-07 excluir um
     * cadastro deixa `participante_id`/`cliente_id` em NULL em vez de apagar o resultado (a
     * consulta foi PAGA e o débito continua no ledger). Sem estas duas colunas, o que sobrevivia
     * era ilegível: nada dizia de quem tinha sido. Mesmo par de `certidoes`, `certidao_pedidos` e
     * `bens_encontrados`, que nascem do mesmo lote e já faziam assim.
     *
     * Só resolve o documento quando ainda não há um: é 1 SELECT por alvo/lote, não por fonte.
     *
     * @param  string  $alvoTipo  'participante' | 'cliente'
     */
    private function linhaDoAlvo(int $loteId, string $alvoTipo, int $alvoId): ConsultaResultado
    {
        $chaveEscopo = $alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';

        // 🔴 TRAVADA (`FOR UPDATE`) até o fim da transação de quem chama: cada escritor regrava o
        // `resultado_dados` INTEIRO, e as fatias da busca nacional e o `CapturarTelaOrigemJob`
        // gravam na mesma linha ao mesmo tempo. Sem a trava, quem lia antes da gravação do outro
        // apagava o bloco dele (TJRO PJe 2º no lote #1161, 22/11/2026).
        $linha = ConsultaResultado::query()->lockForUpdate()->firstOrNew([
            'consulta_lote_id' => $loteId,
            $chaveEscopo => $alvoId,
        ]);

        if ($linha->alvo_documento === null) {
            $documento = $alvoTipo === 'cliente'
                ? Cliente::whereKey($alvoId)->value('documento')
                : Participante::whereKey($alvoId)->value('documento');

            $normalizado = Documento::normalizar($documento === null ? null : (string) $documento);

            $linha->alvo_tipo = $alvoTipo;
            // Cadastro sem documento (alvo só por nome) deixa a coluna NULA em vez de '' — string
            // vazia casaria com toda outra linha sem documento numa busca por alvo.
            $linha->alvo_documento = $normalizado === '' ? null : $normalizado;
        }

        return $linha;
    }

    /**
     * Persiste o mínimo necessário para uma reconsulta reproduzir os parâmetros complementares
     * originais. Fica no próprio resultado agnóstico ao documento; não cria cadastro paralelo.
     *
     * Chamado DUAS vezes por alvo (job): antes do loop de fontes e de novo ao final. A segunda
     * passada é o que salva a reconsulta manual das fontes que exigem complemento vindo do
     * CADASTRO daquele mesmo lote — `data_inicio_atividade` (BCB Valores a Receber de PJ) só
     * entra no alvo quando a minhareceita responde, depois da primeira gravação. Sem ela, um
     * alvo sem a data no cadastro local consultava na primeira vez e ficava INDISPONÍVEL no
     * retry. Gravação sem mudança é descartada (não gera UPDATE por alvo).
     */
    public function gravarContextoAlvo(int $loteId, string $alvoTipo, int $alvoId, array $alvo): void
    {
        DB::transaction(fn () => $this->gravarContextoAlvoTravado($loteId, $alvoTipo, $alvoId, $alvo));
    }

    private function gravarContextoAlvoTravado(int $loteId, string $alvoTipo, int $alvoId, array $alvo): void
    {
        $linha = $this->linhaDoAlvo($loteId, $alvoTipo, $alvoId);
        $dados = $linha->resultado_dados ?? [];
        $campos = [
            'documento', 'tipo_pessoa', 'nome', 'birthdate', 'nome_mae', 'nome_pai',
            // `uf`: em PF vem da ficha (domicílio), não do cadastro do participante — sem gravar
            // aqui, o retry perderia a UF e as fontes com recorte territorial (MPT/PRT) voltariam
            // a ficar INDISPONÍVEIS só na reconsulta.
            'uf', 'uf_nascimento', 'titulo_eleitoral', 'ano', 'data_inicio_atividade',
            // ONDE consultar, escolhido pelo usuário (`App\Support\EscopoConsulta`). `uf` já
            // estava aqui; `municipio` era validado no POST, chegava ao alvo e sumia — então a
            // reconsulta de uma CND Municipal ou de um CEAT/TRT perdia a cidade escolhida e voltava
            // à do cadastro, que é justamente o que o campo existe para poder contrariar.
            'municipio',
            // Documento de identidade do atestado da SSP-SP. Mesmo escopo e retenção da filiação já
            // gravada acima — é o contexto DO LOTE, não um cadastro durável de RG. Sem isto o retry
            // de `antecedentes_sp` cairia em INDISPONÍVEL e o usuário redigitaria o documento.
            'genero', 'rg', 'rg_digito', 'rg_expedicao', 'cin_expedicao',
            // Endereço do imóvel (AVCB da PM-SP): vem do cadastro no lote, então sem gravar aqui a
            // reconsulta da fonte cairia em INDISPONÍVEL.
            'logradouro', 'numero_endereco',
            // Endereço DIGITADO do imóvel (`avcb_imovel`): sem gravar aqui, o reteste de um captcha
            // recusado rodaria sem endereço e cairia em INDISPONÍVEL.
            'imovel_logradouro', 'imovel_numero', 'imovel_cidade',
            // Cidade (chave da lista) e inscrição do IPTU: certidão de IPTU e situação fiscal do
            // imóvel. Fora daqui até 08/12/2026, o "Consultar novamente" voltava sem os dois e a nova
            // tentativa depois de a prefeitura cair rodava sem inscrição (INDISPONÍVEL).
            'imovel_prefeitura', 'inscricao_imobiliaria',
            // Identificadores de IMÓVEL. Ficaram de fora até 2026-08-21, quando o lote #354
            // (`registradores_matricula`, `605` de timeout) mostrou o preço: o resultado guardava
            // só `documento/nome/uf` do alvo, então "Pode pedir de novo quando quiser" significava
            // redigitar matrícula, cartório e município — e a reconciliação do pedido no portal não
            // tinha por onde casar o protocolo de volta com o lote que o pagou.
            //
            // O allowlist de `ConsultaController::dadosPfDoContexto()` já os listava com o
            // comentário "não são gravados no contexto hoje, mas se passarem a ser as fontes que
            // dependem deles voltam sozinhas ao Consultar novamente". É este o commit.
            //
            // Nomes idênticos aos do POST (`ConsultaController` ~2275): o contexto é reinjetado
            // como `dados_pf` na reconsulta, e chave que não bate com a validação vira campo mudo.
            'sql', 'cib', 'nirf', 'car', 'codigo_imovel', 'uf_sede', 'municipio_sede',
            'imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf',
            'parcela_codigo',
            // Certidão de Obra (CNO + aferição): mesmo motivo do bloco acima, e aqui o preço de
            // ficar de fora é maior — o CNO não existe em nenhuma outra tabela nossa, então sem
            // gravá-lo o "Consultar novamente" não teria como reencontrar de QUAL obra era a
            // certidão que o cliente já pagou.
            'cno', 'afericao',
            // JUCESP: o NIRE e o registro do ato, pelo mesmo motivo do bloco de imóvel acima.
            'nire', 'registro',
            // 🔴 Entradas que NÃO são o documento do alvo: a placa do veículo e os três termos de
            // busca inversa da ponte Telegram. Mesma lição do bloco de imóvel logo acima, e o
            // mesmo preço se ficarem de fora — "Consultar novamente" pediria ao usuário que
            // redigitasse a placa ou o telefone que ele já pagou para perguntar, e a fonte voltaria
            // INDISPONÍVEL até ele fazer isso.
            //
            // ⚠️ Nomes idênticos aos do POST (`ConsultaController`) e ao allowlist de
            // `dadosPfDoContexto()`: o contexto é reinjetado como `dados_pf` na reconsulta, e chave
            // que não bate com a validação vira campo mudo.
            'placa', 'nome_busca', 'telefone', 'email',
            // QUAIS campos de lugar o usuário escolheu (`EscopoConsulta`). Sem a lista, a
            // reconsulta não distingue escolha de cadastro e o cadastro vencia: a CND estadual do
            // MT voltou como SP no reteste (lote 1535, 10/12/2026).
            \App\Support\EscopoConsulta::CHAVE_ESCOLHIDOS,
        ];
        $contexto = array_filter(
            array_intersect_key($alvo, array_flip($campos)),
            fn ($valor) => $valor !== null && $valor !== '' && $valor !== [],
        );

        // `==` (não `===`): compara par a par ignorando a ORDEM das chaves — o alvo enriquecido
        // pelo cadastro pode trazer os mesmos valores em ordem diferente.
        if ($linha->exists && ($dados['_alvo_contexto'] ?? null) == $contexto) {
            return;
        }

        $dados['_alvo_contexto'] = $contexto;
        $linha->resultado_dados = $dados;
        $linha->status ??= ConsultaResultado::STATUS_PENDENTE;
        $linha->save();
    }

    /**
     * Registra as células da matriz que NÃO rodam neste alvo, com o motivo.
     *
     * É a diferença entre "esta fonte não se aplica a este CPF" e "esta fonte falhou": sem a
     * trilha, o lote parcial chegava na tela de resultado indistinguível de um lote com furo, e a
     * fonte ausente parecia erro nosso. Não cobra, não executa — só explica.
     *
     * Convive com `_alvo_contexto` no mesmo prefixo `_`: chave de fonte nunca começa com
     * underscore, então `chavesPersistidas()` continua sem confundir metadado com resultado.
     *
     * @param  string  $alvoTipo  'participante' | 'cliente'
     * @param  array<string, array{motivo: string, detalhe: string, campos: list<string>}>  $exclusoes
     */
    public function gravarFontesExcluidas(int $loteId, string $alvoTipo, int $alvoId, array $exclusoes): void
    {
        if ($exclusoes === []) {
            return;
        }

        DB::transaction(fn () => $this->gravarFontesExcluidasTravado($loteId, $alvoTipo, $alvoId, $exclusoes));
    }

    /** @param  array<string, array{motivo: string, detalhe: string, campos: list<string>}>  $exclusoes */
    private function gravarFontesExcluidasTravado(int $loteId, string $alvoTipo, int $alvoId, array $exclusoes): void
    {
        $linha = $this->linhaDoAlvo($loteId, $alvoTipo, $alvoId);

        $dados = $linha->resultado_dados ?? [];
        if ($linha->exists && ($dados['_fontes_excluidas'] ?? null) == $exclusoes) {
            return;
        }

        $dados['_fontes_excluidas'] = $exclusoes;
        $linha->resultado_dados = $dados;
        $linha->status ??= ConsultaResultado::STATUS_PENDENTE;
        $linha->save();
    }

    /** Registra execução real no JSON existente; não participa da cobrança/idempotência. */
    public function gravarRedeExecucao(int $loteId, string $alvoTipo, int $alvoId, array $execucao): void
    {
        $linha = $this->linhaDoAlvo($loteId, $alvoTipo, $alvoId);
        if (! $linha->exists) {
            $linha->status ??= ConsultaResultado::STATUS_PENDENTE;
            $linha->save();
        }
        // Atualiza somente esta chave: uma entrega diferida pode gravar a resposta em paralelo.
        \Illuminate\Support\Facades\DB::update(
            "UPDATE consulta_resultados SET resultado_dados = jsonb_set(COALESCE(resultado_dados, '{}'::jsonb), '{_rede_execucao}', ?::jsonb), updated_at = ? WHERE id = ?",
            [json_encode($execucao, JSON_THROW_ON_ERROR), now(), $linha->id],
        );
    }

    /**
     * Chaves de fonte já persistidas para este alvo no lote (top-level de resultado_dados).
     * Usado pelo job p/ idempotência: em retry, não re-consultar (nem re-cobrar) o que já rodou.
     *
     * @param  string  $alvoTipo  'participante' | 'cliente'
     * @return string[]
     */
    public function chavesPersistidas(int $loteId, string $alvoTipo, int $alvoId): array
    {
        $chaveEscopo = $alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';

        $linha = ConsultaResultado::where('consulta_lote_id', $loteId)
            ->where($chaveEscopo, $alvoId)
            ->first();

        return $linha ? array_keys($linha->resultado_dados ?? []) : [];
    }

    /**
     * @param  string  $alvoTipo  'participante' | 'cliente'
     */
    public function gravar(int $loteId, string $alvoTipo, int $alvoId, ResultadoFonte $resultado): void
    {
        DB::transaction(fn () => $this->gravarTravado($loteId, $alvoTipo, $alvoId, $resultado));
    }

    private function gravarTravado(int $loteId, string $alvoTipo, int $alvoId, ResultadoFonte $resultado): void
    {
        $linha = $this->linhaDoAlvo($loteId, $alvoTipo, $alvoId);

        $dados = $linha->resultado_dados ?? [];

        // merge: campos da fonte sobrescrevem; consultas_realizadas acumula sem duplicar
        $realizadas = array_values(array_unique(array_merge(
            $dados['consultas_realizadas'] ?? [],
            $resultado->dados['consultas_realizadas'] ?? [],
        )));

        // 🔴 O merge é POR CHAVE DE TOPO: o bloco novo da fonte substitui o antigo inteiro, e com
        // ele ia embora o ponteiro do comprovante que a passada anterior arquivou (retry da mesma
        // fonte, etapa 2 que reescreve o bloco). O arquivo continuava no disco sem dono — pesando
        // na cota e sem caminho de volta à tela de origem. Ver
        // ComprovanteArquivador::preservarComprovanteAnterior(). `$resultado->dados` é readonly:
        // o histórico é costurado numa cópia.
        $novos = $resultado->dados;
        foreach ($novos as $chave => $blocoNovo) {
            if (is_array($blocoNovo) && is_array($dados[$chave] ?? null)) {
                $novos[$chave] = ComprovanteArquivador::preservarComprovanteAnterior(
                    $dados[$chave],
                    $blocoNovo,
                );
            }
        }

        $dados = array_merge($dados, $novos);
        if ($realizadas) {
            $dados['consultas_realizadas'] = $realizadas;
        }

        // Fonte que ENTREGOU RESPOSTA (sucesso, ou um desfecho reconhecido tipo
        // INDETERMINADO/NAO_ENCONTRADA/impedimento real — ex.: CrfFgtsFonte mapeando
        // `erro_participante` p/ "Irregular") — limpa qualquer marca de erro anterior dela. Sem
        // isso, uma marca de retry de tentativa passada nunca seria limpa (o status aqui não é
        // literalmente 'sucesso'), e o botão de reconsulta continuaria oferecido pra uma fonte que
        // já deu um resultado definitivo.
        //
        // 🔴 A pergunta é `entregouResposta()`, NÃO "o bloco veio não-vazio". Fonte em `retry` pode
        // produzir bloco só para aparecer na tela (CndFederalDiretaFonte, lote 564) — apagar a
        // marca de erro por causa dele fazia a pendência se declarar entregue no primeiro ciclo.
        $limpouProprioErro = false;

        if ($resultado->entregouResposta() && isset($dados['_fontes_erro'][$resultado->chave])) {
            unset($dados['_fontes_erro'][$resultado->chave]);
            $limpouProprioErro = true;
            if (empty($dados['_fontes_erro'])) {
                unset($dados['_fontes_erro']);
            }
        }

        // Trilha do operador (`/app/admin/consultas`): o código do provedor QUANDO DEU CERTO não
        // sobrevivia em lugar nenhum — `_fontes_erro` só nasce na falha, e o bloco normalizado da
        // fonte guarda o dado, nunca o `200`. Sem isto, "por que essa consulta veio assim?" só
        // tinha o log de aplicação como resposta, e nem ele dizia se a origem cobrou (`billable`).
        //
        // Prefixo `_` pelo mesmo contrato de `_alvo_contexto`/`_fontes_erro`: é metadado, não chave
        // de fonte — então não entra na idempotência de retry de `chavesPersistidas()`.
        $meta = is_array($dados['_fontes_meta'] ?? null) ? $dados['_fontes_meta'] : [];
        $meta[$resultado->chave] = [
            'codigo' => $resultado->codigo,
            'billable' => $resultado->billable,
            'status' => $resultado->status,
            'custo' => $resultado->custoCreditos,
            // O que o CLIENTE pagou por esta fonte no pedido (bruto, antes de estorno). A 1ª
            // gravação vence: retry e re-execução regravam o meta, mas não mudam o que o pedido
            // original cobrou. Lido pela trilha do admin, ao lado do custo do provedor.
            'preco' => $meta[$resultado->chave]['preco'] ?? $this->precoVendaDe($resultado->chave),
            'em' => now()->toIso8601String(),
        ];
        // Retry regrava o meta: `inicio` fica o da 1ª tentativa e `duracao_ms` SOMA as tentativas
        // (tempo ocupado na origem; a espera do cooldown entre elas fica de fora, `em` − `inicio`
        // a inclui).
        $marca = "{$loteId}:{$alvoTipo}:{$alvoId}:{$resultado->chave}";
        $anterior = (array) (($dados['_fontes_meta'] ?? [])[$resultado->chave] ?? []);
        if (isset($anterior['inicio'])) {
            $meta[$resultado->chave]['inicio'] = $anterior['inicio'];
            $meta[$resultado->chave]['duracao_ms'] = (int) ($anterior['duracao_ms'] ?? 0);
        }
        $provedor = $this->provedores[$marca] ?? $anterior['provedor'] ?? null;
        unset($this->provedores[$marca]);
        if ($provedor !== null) {
            $meta[$resultado->chave]['provedor'] = $provedor;
        }
        if (isset($this->inicios[$marca])) {
            $inicio = $this->inicios[$marca];
            unset($this->inicios[$marca]);
            $meta[$resultado->chave]['inicio'] ??= $inicio->format('Y-m-d\TH:i:s.vP');
            $meta[$resultado->chave]['duracao_ms'] = ($meta[$resultado->chave]['duracao_ms'] ?? 0)
                + max(0, (int) round(now()->getTimestampMs() - $inicio->getTimestampMs()));
            // Fim com milissegundos, ao lado de `inicio`. `em` fica em segundos porque há leitor que
            // o compara como texto (`RedeOficialPresenter`); com ele, fatia de menos de 1 s saía
            // com duração negativa no relatório (TJDFT, #1130).
            $meta[$resultado->chave]['fim'] = now()->format('Y-m-d\TH:i:s.vP');
        }
        $dados['_fontes_meta'] = $meta;

        $linha->resultado_dados = $dados;
        // `nao_encontrado`, `indeterminado` e algumas recusas da origem podem produzir um bloco
        // terminal útil. Isso é RESPOSTA, não falha da linha. Antes, uma busca por nome sem
        // candidatos era cobrada e persistida corretamente como `nada_consta`, mas a linha recebia
        // status `erro` só porque o status canônico do provider não se chama literalmente
        // `sucesso`; a tela então escondia o desfecho atrás de um badge vermelho.
        //
        // 🔴 Bloco não-vazio não basta: as fontes Direct Data mapeiam TODO status não-sucesso para
        // um bloco `NAO_CONSULTADA`, que tem conteúdo e não é resposta. Um `400` em documento
        // malformado gravava `sucesso` e, por não estar vazio, ainda pulava o `error_message`
        // abaixo — linha verde, sem texto de erro, sobre consulta que não aconteceu.
        $linha->status = $resultado->entregouResposta()
            ? 'sucesso'
            : ($this->statusResolvido($linha->status) ?: 'erro');
        // Só descreve a falha da LINHA a fonte que não produziu bloco algum. Um desfecho bom que
        // chega por status não-sucesso (612 = nada consta) traz `mensagem` do provedor e apagava
        // o erro real de outra fonte: no lote 264 o 612 do mandado de prisão sobrescreveu o 608
        // do antecedentes, e a linha exibia a mensagem da fonte que tinha dado certo.
        if ($resultado->status !== 'sucesso'
            && $resultado->mensagem
            && (empty($resultado->dados) || $resultado->apenasNaoConsulta())) {
            $linha->error_message = $resultado->mensagem;
        } elseif ($limpouProprioErro && empty($dados['_fontes_erro'])) {
            // 🔴 A fonte que estava em erro ENTREGOU, e não sobrou nenhuma outra ⇒ a mensagem de
            // erro da LINHA está velha, e some.
            //
            // Sem isto o texto sobrevivia à entrega: no lote #568 (2026-09-04) a CNDT falhou,
            // virou pendência e foi entregue no dia seguinte pelo reprocessamento — e a linha
            // continuou dizendo "a landing não trouxe o botão Emitir Certidão" sobre uma certidão
            // que ESTAVA ali. `publicErrorUi()` desenha o erro só de o campo não ser nulo, então o
            // cliente lia a falha ao lado do resultado dela.
            //
            // 🔴 As DUAS condições são necessárias, e a primeira custou uma regressão:
            //
            //  - **`$limpouProprioErro`** — só quem estava marcado em erro pode apagar a mensagem.
            //    `error_message` e `_fontes_erro` são escritos por chamadas DIFERENTES (`gravar()`
            //    e `marcarErroFonte()`), então o mapa pode estar vazio com uma falha real descrita
            //    no campo. Sem esta metade, o 612 "nada consta" do `mandado_prisao` apagava o 608
            //    do `antecedentes_pf` — o mesmo lote 264 que o teste acima protege, só que pelo
            //    outro lado.
            //  - **mapa vazio** — o campo é um só para a linha inteira e não guarda quem o
            //    escreveu. Enquanto sobrar qualquer fonte em erro, a mensagem pode ser dela.
            $linha->error_message = null;
        }
        $linha->consultado_em = now();
        $linha->save();
    }

    /**
     * Registra a ORIGEM da falha de uma fonte que não retornou resultado, num mapa reservado
     * `_fontes_erro` (chave da fonte → objeto {origem, status, codigo, tentativas}). Não é chave
     * de fonte, então NÃO entra na idempotência de retry — a fonte segue re-consultável.
     *
     * `tentativas` é preservado entre marcações (uma re-falha não zera o contador de retries).
     *
     * @param  string  $alvoTipo  'participante' | 'cliente'
     * @param  string  $origem  'interno' (exceção nossa) | 'integracao' (fonte externa falhou)
     * @param  string|null  $status  classe do código: 'retry' (transitório) | 'fatal' (permanente); null p/ 'interno'
     * @param  int|null  $codigo  código bruto do provedor (ex.: 600) — debug/UI
     * @param  bool  $reconciliado  a origem foi consultada e CONFIRMOU que não protocolou nada
     *                              (`FonteReconciliavelPorLista`). Só faz sentido em fonte cuja
     *                              repetição custa emolumento; muda a frase que a tela de
     *                              reconsulta mostra, de "pode ter sido pedido" para "não foi".
     * @param  bool  $origemRespondeu  a origem RESPONDEU sobre o alvo e não havia o que emitir
     *                                 (`FonteBloqueioReembolsavel`): o `fatal` existe só para
     *                                 estornar. A trilha do admin mostra "sem emissão", não falha.
     * @param  string|null  $mensagem  o recado DESTA fonte. `error_message` é uma coluna só por
     *                                 alvo e fica com a última fonte que falhou — com duas
     *                                 falhas, a trilha mostrava a mensagem de uma na outra.
     */
    public function marcarErroFonte(
        int $loteId,
        string $alvoTipo,
        int $alvoId,
        string $chave,
        string $origem,
        ?string $status = null,
        ?int $codigo = null,
        bool $reconciliado = false,
        bool $origemRespondeu = false,
        ?string $mensagem = null,
    ): void {
        DB::transaction(fn () => $this->marcarErroFonteTravado(
            $loteId, $alvoTipo, $alvoId, $chave, $origem, $status, $codigo, $reconciliado, $origemRespondeu, $mensagem,
        ));
    }

    private function marcarErroFonteTravado(
        int $loteId,
        string $alvoTipo,
        int $alvoId,
        string $chave,
        string $origem,
        ?string $status,
        ?int $codigo,
        bool $reconciliado,
        bool $origemRespondeu,
        ?string $mensagem,
    ): void {
        $linha = $this->linhaDoAlvo($loteId, $alvoTipo, $alvoId);

        $dados = $linha->resultado_dados ?? [];
        $erros = $this->normalizarFontesErro($dados['_fontes_erro'] ?? []);
        $tentativas = $erros[$chave]['tentativas'] ?? 0; // preserva numa re-falha

        $erros[$chave] = [
            'origem' => $origem,
            'status' => $status,
            'codigo' => $codigo,
            'tentativas' => $tentativas,
        ];

        // Gravado só quando VERDADEIRO: entrada antiga sem a chave continua lida como "não
        // conferido", que é a leitura segura para um registro anterior à reconciliação existir.
        if ($reconciliado) {
            $erros[$chave]['reconciliado'] = true;
        }
        if ($origemRespondeu) {
            $erros[$chave]['origem_respondeu'] = true;
        }
        if (filled($mensagem)) {
            $erros[$chave]['mensagem'] = $mensagem;
        }
        $dados['_fontes_erro'] = $erros;

        $linha->resultado_dados = $dados;
        $linha->status = $this->statusResolvido($linha->status) ?: 'erro';
        $linha->consultado_em = now();
        $linha->save();
    }

    /**
     * Status "real" da linha para o cálculo de desfecho. O placeholder PENDENTE gravado por
     * gravarContextoAlvo ANTES do loop de fontes NÃO é um desfecho: precisa ceder para
     * 'sucesso'/'erro' quando uma fonte de fato grava. Sem isso, um alvo cujas fontes TODAS
     * falham (ex.: PF sem cadastro auto) ficaria preso em 'pendente' num lote já CONCLUIDO.
     */
    private function statusResolvido(?string $status): ?string
    {
        return $status === ConsultaResultado::STATUS_PENDENTE ? null : $status;
    }

    /**
     * Normaliza o mapa `_fontes_erro`. Retrocompat: entradas legadas eram string
     * ('integracao'|'interno'); viram objeto. 'integracao' legado assume status 'retry' (era o
     * único caso que disparava marca de integração antes do enriquecimento).
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, array{origem:string,status:?string,codigo:?int,tentativas:int}>
     */
    public function normalizarFontesErro(array $raw): array
    {
        $out = [];
        foreach ($raw as $chave => $val) {
            if (is_string($val)) {
                $out[$chave] = [
                    'origem' => $val,
                    'status' => $val === 'integracao' ? 'retry' : null,
                    'codigo' => null,
                    'tentativas' => 0,
                ];
            } elseif (is_array($val)) {
                $out[$chave] = [
                    'origem' => $val['origem'] ?? 'integracao',
                    'status' => $val['status'] ?? null,
                    'codigo' => $val['codigo'] ?? null,
                    'tentativas' => (int) ($val['tentativas'] ?? 0),
                ];

                // Preservado explicitamente: este normalizador RECONSTRÓI a entrada, então tudo que
                // não for copiado aqui é apagado na próxima marcação ou no incremento de tentativa —
                // e o veredito da origem sobre o emolumento não pode evaporar por causa disso.
                if (($val['reconciliado'] ?? false) === true) {
                    $out[$chave]['reconciliado'] = true;
                }
                if (($val['origem_respondeu'] ?? false) === true) {
                    $out[$chave]['origem_respondeu'] = true;
                }
                if (is_string($val['mensagem'] ?? null) && $val['mensagem'] !== '') {
                    $out[$chave]['mensagem'] = $val['mensagem'];
                }
            }
        }

        return $out;
    }

    /**
     * Incrementa o contador de tentativas de uma fonte em falha (chamado ao disparar uma
     * reconsulta paga). No-op se a fonte não estiver marcada.
     *
     * @param  string  $alvoTipo  'participante' | 'cliente'
     */
    public function incrementarTentativaFonte(int $loteId, string $alvoTipo, int $alvoId, string $chave): void
    {
        DB::transaction(fn () => $this->incrementarTentativaFonteTravado($loteId, $alvoTipo, $alvoId, $chave));
    }

    private function incrementarTentativaFonteTravado(int $loteId, string $alvoTipo, int $alvoId, string $chave): void
    {
        $chaveEscopo = $alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';

        // Travada pelo mesmo motivo de `linhaDoAlvo()`: regrava o JSON inteiro.
        $linha = ConsultaResultado::where('consulta_lote_id', $loteId)
            ->where($chaveEscopo, $alvoId)
            ->lockForUpdate()
            ->first();
        if (! $linha) {
            return;
        }

        $dados = $linha->resultado_dados ?? [];
        $erros = $this->normalizarFontesErro($dados['_fontes_erro'] ?? []);
        if (! isset($erros[$chave])) {
            return;
        }

        $erros[$chave]['tentativas'] = (int) $erros[$chave]['tentativas'] + 1;
        $dados['_fontes_erro'] = $erros;
        $linha->resultado_dados = $dados;
        $linha->save();
    }

    /**
     * Preço vendido da chave. Depois do `CaminhoDiretoResolver::efetiva()` a chave gravada é a da
     * direta, e o preço mora na chave VENDIDA — mesma volta de `ProcessarConsultaJob::valorEstornavel()`.
     */
    private function precoVendaDe(string $chave): ?float
    {
        if ($this->precosVenda === null) {
            return null;
        }

        if (! array_key_exists($chave, $this->precosVenda)) {
            $vendida = array_search($chave, \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);
            $chave = $vendida !== false ? $vendida : $chave;
        }

        return array_key_exists($chave, $this->precosVenda) ? round((float) $this->precosVenda[$chave], 2) : null;
    }
}
