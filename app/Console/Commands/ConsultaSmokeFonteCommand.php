<?php

namespace App\Console\Commands;

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use App\Support\Documento;
use Illuminate\Console\Command;

/**
 * Smoke test de UMA fonte de consulta (advocacia/PF) num único alvo: chama o InfoSimples de
 * verdade (1 consulta paga), monta os params pela própria Fonte e imprime o contrato cru
 * (code, header.price/billable, errors[], chaves de data[0]). NÃO debita saldo, NÃO persiste,
 * NÃO cria lote — bypassa Fonte::pronta() de propósito (o objetivo é validar params ANTES de
 * abrir o gate). Serve pra confirmar a grafia dos params sem re-consultar às cegas.
 *
 *   php artisan consulta:smoke-fonte cadastro_pf --cpf=08403652178 --birthdate=2002-08-07
 *   php artisan consulta:smoke-fonte pgfn_devedores --cnpj=19131243000197
 *
 * SEGURANÇA: configure CONSULTAS_INFOSIMPLES_TESTE_CPFS (ou _CNPJS) com o documento de teste
 * ANTES de rodar — o InfoSimplesProvider bloqueia qualquer documento fora da allowlist sem
 * chamar (sem cobrar). O comando avisa quando a allowlist não cobre o documento.
 *
 * ⚠️ **FONTE COM ATO NA ORIGEM NÃO É SONDA DE LEITURA.** São duas famílias, e as duas protocolam
 * um requerimento REAL em nome do alvo, com o e-mail de sistema como solicitante:
 * `FonteDuasEtapas` (TJSP, TJSC, TJMS, TJRJ — a etapa 2 é colhida por polling) e
 * `FonteEntregaEmail` (`certidao_trf`/CJF — o PDF chega na caixa de sistema em ~6h e é casado pelo
 * ingestor IMAP). O TRF3 **não** entra na lista: `CertidaoTrf3Fonte` resolve na etapa 1, é
 * single-call. Como o smoke não persiste nada, o pedido nascia ÓRFÃO: existia na
 * origem e não no banco, então ninguém colhia a etapa 2 e o protocolo virava lixo — aconteceu duas
 * vezes (TJSP em 2026-07-31, nº perdido; TJSC nº 7253495 em 2026-08-02). Pior: o tribunal recusa o
 * pedido seguinte por DUPLICIDADE (`620` **billable**), então o órfão ainda bloqueia o retry.
 *
 * Por isso `--registrar-pedido` existe: cria o `CertidaoPedido` da etapa 1 — trilha de POLLING
 * nas 2 etapas, trilha de E-MAIL na entrega assíncrona — e o sweep `certidoes:verificar-pedidos`
 * (ou o ingestor IMAP) passa a colher a etapa 2 como num lote normal. Sem a flag, o comando AVISA
 * antes de chamar. Sem o pedido, o PDF do CJF cai em `certidao_emails_quarentena` como `sem_match`
 * e só sai de lá com triagem manual.
 */
class ConsultaSmokeFonteCommand extends Command
{
    protected $signature = 'consulta:smoke-fonte {fonte : chave da fonte (ex.: cadastro_pf)}'
        .' {--cpf= : CPF do alvo (11 dígitos)}'
        .' {--cnpj= : CNPJ do alvo (14 dígitos)}'
        .' {--birthdate= : data de nascimento ISO AAAA-MM-DD (fontes PF que exigem)}'
        .' {--nome= : nome/razão social do alvo}'
        .' {--nome-mae= : nome da mãe (antecedentes)}'
        .' {--nome-pai= : nome do pai (antecedentes)}'
        .' {--uf= : UF (nascimento/sede, conforme a fonte)}'
        .' {--ano= : ano-base (ibama_autuacoes)}'
        .' {--sql= : SQL do imóvel, 11 dígitos (fontes municipais de imóvel de São Paulo)}'
        .' {--cno= : CNO da obra, 12 dígitos com DV (cnd_obra), quem o tem é o responsável pela obra}'
        .' {--afericao= : aferição da obra, 3 dígitos (cnd_obra): padrão 000}'
        .' {--nire= : NIRE da empresa (JUCESP, endereça UMA empresa, sem passar pela busca)}'
        .' {--codigo-imovel= : código do imóvel no SNCR (sncr_ccir), sai do sigef_detalhes_parcela}'
        .' {--uf-sede= : UF da SEDE DO IMÓVEL (sncr_ccir), não é a do cartório}'
        .' {--municipio-sede= : município da SEDE DO IMÓVEL (sncr_ccir)}'
        .' {--car= : nº de inscrição no Cadastro Ambiental Rural (car_imovel, car_demonstrativo, onr_mapa_registro)}'
        .' {--cib= : CIB do imóvel (cafir_imovel, nirf_imovel, cib_imovel)}'
        .' {--nirf= : NIRF do imóvel rural (nirf_imovel: tem precedência sobre o CIB)}'
        .' {--natureza-juridica= : natureza do titular declarante (sncr_ccir, o select "Pessoa Titular Declarante" do SNCR)}'
        .' {--parcela= : código (UUID) da parcela SIGEF, sai de sigef_parcelas, nunca digitado}'
        .' {--protocolo= : protocolo do ato arquivado na JUCESP (jucesp_documento), sai de jucesp_documentos}'
        .' {--registro= : registro do ato arquivado na JUCESP (jucesp_documento), OBRIGATÓRIO na origem, sai de jucesp_documentos}'
        .' {--genero= : MASCULINO|FEMININO (atestado da SSP-SP)}'
        .' {--rg= : RG sem o dígito (atestado da SSP-SP)}'
        .' {--nacionalidade= : nacionalidade do consultado (TJAL exige; texto livre na tela)}'
        .' {--estado-civil= : estado civil do consultado (TJAL exige; a fonte traduz para o código do portal)}'
        .' {--rg-digito= : dígito de controle do RG}'
        .' {--rg-expedicao= : expedição do RG, ISO AAAA-MM-DD}'
        .' {--cin-expedicao= : expedição da CIN, ISO AAAA-MM-DD (alternativa ao RG)}'
        .' {--orgao-expedidor= : órgão expedidor do RG (TJBA e TJRS exigem em PF)}'
        .' {--uf-rg= : UF de expedição do RG (TJRS exige em PF)}'
        .' {--logradouro= : logradouro do endereço da PF (TJRS exige; em PJ vem do --com-cadastro)}'
        .' {--numero-endereco= : número do endereço da PF (TJRS exige)}'
        .' {--data-consulta= : data de referência ISO AAAA-MM-DD (pref_sp_valor_referencia)}'
        .' {--data-inicio= : início do intervalo ISO AAAA-MM-DD (comprot_processo)}'
        .' {--data-fim= : fim do intervalo ISO AAAA-MM-DD (comprot_processo)}'
        .' {--processo= : número do processo (cade_processos)}'
        .' {--comarca= : comarca regional (tjrj_processos: OBRIGATÓRIA na origem 1)}'
        .' {--competencia= : competência da busca processual (tjrj_processos, OBRIGATÓRIA na origem 1)}'
        .' {--origem= : origem/instância da busca processual (tjrj_processos: 1/2/3)}'
        .' {--ano-inicial= : ano inicial da janela de busca (tjrj_processos, default da origem é 2025)}'
        .' {--ano-final= : ano final da janela de busca (tjrj_processos)}'
        .' {--abertura= : data de abertura da PJ ISO AAAA-MM-DD (bcb_valores_receber PJ)}'
        .' {--municipio= : município do alvo}'
        .' {--com-cadastro : roda o cadastro (minhareceita, grátis p/ PJ) ANTES e injeta uf/município/'
        .'razão/abertura no alvo, espelha produção (o cadastro roda junto com a fonte no lote real)}'
        .' {--pagina= : página da relação (fontes paginadas, cada página é uma chamada PAGA)}'
        .' {--dump= : grava o JSON cru COMPLETO da resposta neste caminho, reler é grátis, repetir a'
        .' chamada custa outra consulta}'
        .' {--registrar-pedido : fontes de 2 ETAPAS, cria o CertidaoPedido da etapa 1 para o sweep colher a etapa 2 (sem isto o protocolo fica órfão no tribunal); exige --user}'
        .' {--user= : id do usuário, dono do pedido em --registrar-pedido e origem do cpf_solicitante (CEAT), como no job}'
        .' {--force : pula a confirmação interativa (execução não-interativa)}';

    protected $description = 'Consulta UMA fonte no InfoSimples e imprime o contrato cru, sem cobrar saldo nem persistir';

    public function handle(FonteRegistry $registry, ProviderResolver $resolver): int
    {
        $chave = (string) $this->argument('fonte');
        $fonte = $registry->get($chave);

        if ($fonte === null) {
            $this->error("Fonte '{$chave}' não registrada.");

            return self::FAILURE;
        }

        $cpf = preg_replace('/\D/', '', (string) $this->option('cpf'));
        $cnpj = Documento::normalizar((string) $this->option('cnpj'));
        $tipoPessoa = $cpf !== '' ? 'PF' : 'PJ';

        // Fonte endereçada só pelo NÚMERO do processo (consulta unificada da Justiça do Trabalho)
        // não tem documento de parte para informar — exigi-lo aqui tornaria o smoke impossível
        // justamente na família que mais precisa dele. `aplicavelPara()` continua sendo o guard.
        $processo = preg_replace('/\D/', '', (string) $this->option('processo'));

        if ($cpf === '' && $cnpj === '' && $processo === '') {
            $this->error('Informe --cpf, --cnpj ou --processo.');

            return self::FAILURE;
        }

        // Monta o alvo no mesmo shape que o ProcessarConsultaJob injeta na Fonte.
        $alvo = array_filter([
            'tipo_pessoa' => $tipoPessoa,
            'documento' => $cpf !== '' ? $cpf : $cnpj,
            'cpf' => $cpf ?: null,
            'cnpj' => $cnpj ?: null,
            'birthdate' => $this->option('birthdate'),
            'nome' => $this->option('nome'),
            'razao_social' => $this->option('nome'),
            'nome_mae' => $this->option('nome-mae'),
            'nome_pai' => $this->option('nome-pai'),
            'uf' => $this->option('uf'),
            'uf_nascimento' => $this->option('uf'),
            'municipio' => $this->option('municipio'),
            'ano' => $this->option('ano'),
            'sql' => $this->option('sql'),
            // Certidão de Obra. O CNO não é derivável de nada que já temos (nem do SQL, nem da
            // matrícula): num smoke ele vem do responsável pela obra, como o número do IPTU.
            'cno' => $this->option('cno'),
            'afericao' => $this->option('afericao'),
            'nire' => $this->option('nire'),
            'parcela_codigo' => $this->option('parcela'),
            'protocolo' => $this->option('protocolo'),
            'registro' => $this->option('registro'),
            // Identificadores de IMÓVEL rural. Cada família entra pelo seu, e nenhum deles é
            // digitado de cabeça: o `codigo_imovel` sai do `sigef_detalhes_parcela`, o CAR do
            // recibo do SICAR, o CIB/NIRF do carnê do ITR.
            'codigo_imovel' => $this->option('codigo-imovel'),
            'uf_sede' => $this->option('uf-sede'),
            'municipio_sede' => $this->option('municipio-sede'),
            'car' => $this->option('car'),
            'cib' => $this->option('cib'),
            'nirf' => $this->option('nirf'),
            'natureza_juridica' => $this->option('natureza-juridica'),
            'genero' => $this->option('genero'),
            'rg' => $this->option('rg'),
            'nacionalidade' => $this->option('nacionalidade'),
            'estado_civil' => $this->option('estado-civil'),
            'rg_digito' => $this->option('rg-digito'),
            'rg_expedicao' => $this->option('rg-expedicao'),
            'cin_expedicao' => $this->option('cin-expedicao'),
            'orgao_expedidor' => $this->option('orgao-expedidor'),
            'uf_rg' => $this->option('uf-rg'),
            'logradouro' => $this->option('logradouro'),
            'numero_endereco' => $this->option('numero-endereco'),
            'data_consulta' => $this->option('data-consulta'),
            'data_inicio' => $this->option('data-inicio'),
            'data_fim' => $this->option('data-fim'),
            'processo' => $this->option('processo'),
            'comarca_regional' => $this->option('comarca'),
            'competencia' => $this->option('competencia'),
            'origem' => $this->option('origem'),
            'ano_inicial' => $this->option('ano-inicial'),
            'ano_final' => $this->option('ano-final'),
            'pagina' => $this->option('pagina'),
            'data_inicio_atividade' => $this->option('abertura'),
            'data_abertura_empresa' => $this->option('abertura'),
        ], fn ($v) => $v !== null && $v !== '');

        // Espelha produção: no lote real o cadastro roda ANTES e injeta uf/município/razão/abertura
        // no alvo, que as fontes seguintes (ex.: bcb_valores_receber PJ) consomem. Grátis p/ PJ
        // (minhareceita); PF usaria o cadastro_pf pago, então só faz sentido em PJ.
        if ($this->option('com-cadastro') && $cnpj !== '') {
            $alvo = $this->injetarCadastro($alvo, $cnpj);
        }

        // Solicitante (CPF e, no TRT18, o nome) do mesmo lugar que o `ProcessarConsultaJob` lê. A
        // CEAT o exige, e sem esta linha o smoke não tinha como recebê-lo — `aplicavelPara()`
        // recusava o alvo e nenhum TRT podia ser medido pela via oficial (trava achada em
        // 2026-09-11, antes de medir os 19 TRTs restantes). Pelo id e não por `--cpf-solicitante`:
        // CPF digitado na linha de comando fica no histórico do shell e na lista de processos.
        $alvo = \App\Support\SolicitanteConta::injetar($alvo, (int) $this->option('user'));

        if (! $fonte->aplicavelPara($alvo)) {
            $this->warn('Fonte não aplicável a este alvo (não cobraria em produção): '.$fonte->motivoIndisponivel($alvo));
            $this->line('Faltam campos de --option? Requisitos PF em config/advocacia.php (requisitos_pf).');

            return self::FAILURE;
        }

        $slug = $fonte->slugPara($alvo);
        $params = $fonte->params($alvo);

        // O provider vem da FONTE, não é mais fixo no InfoSimples: desde que existem origens
        // gratuitas (minhareceita, CETESB) e o dump da RFB, prender o smoke a um provedor deixava
        // as demais sem nenhuma forma de conferir contrato pela via oficial.
        $provider = $resolver->resolver($fonte->provider());
        $paga = ! in_array($fonte->provider(), (array) config('consultas.providers_gratuitos', []), true);

        // Espelha o guard do provider: avisa se a allowlist de teste NÃO cobre o documento
        // (nesse caso a chamada seria bloqueada sem cobrar — o smoke não testaria nada).
        //
        // 🔴 A allowlist é POR PROVEDOR. Enquanto esta linha lia sempre a da InfoSimples, um smoke
        // Direct Data conferia a lista errada: dizia "cobre" e o `DirectDataProvider` bloqueava a
        // chamada pela SUA allowlist, ou o inverso — o operador via "NÃO cobre", desistia, e a
        // proteção que ele achava ausente estava lá. Chave por provedor, com o nome real da env.
        $docParam = $cpf !== '' ? $cpf : $cnpj;
        $prefixo = $fonte->provider() === 'directdata' ? 'directdata' : 'infosimples';
        $allowlist = (array) config("consultas.{$prefixo}_teste_".($cpf !== '' ? 'cpfs' : 'cnpjs'), []);
        // Origem gratuita não tem allowlist a respeitar — a proteção existe para o saldo, e aqui
        // não há saldo em risco. Tratar como "coberto" evita abortar um smoke que não custa nada.
        $coberto = ! $paga || $allowlist === [] || in_array($docParam, $allowlist, true);

        // O custo é do PROVEDOR, não do produto: a Direct Data cobra por tabela (R$ 1,80–4,55,
        // ordem de grandeza 10x a InfoSimples), e anunciar "~R$0,20" antes de uma chamada de
        // R$ 3,50 treinava o operador a confirmar sem ler. Cada provedor diz o seu.
        $paga
            ? $this->warn('⚠️  Isto faz 1 consulta PAGA ao '.match ($fonte->provider()) {
                'directdata' => 'Direct Data (preço de TABELA do catálogo, R$ 1,80–4,55 conforme a API)',
                'sollos' => 'Sollos (preço da consulta na conta: docs/provedores/sollos/catalogo.md)',
                default => 'InfoSimples (~R$0,20–0,26)',
            }.'. Não cobra saldo nem persiste.')
            : $this->info("Origem GRATUITA ({$fonte->provider()}): a chamada não custa nada. Não cobra saldo nem persiste.");
        $this->line("Fonte: {$chave} | slug: {$slug} | tipo: {$tipoPessoa}");

        // Fonte de 2 etapas: a etapa 1 é um ATO no tribunal, não uma leitura. Avisar ANTES da
        // chamada é o que impede o protocolo órfão — depois de protocolar não há desfazer, e o
        // tribunal passa a recusar o retry por duplicidade (620 billable).
        $duasEtapas = $fonte instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas;
        // A entrega por e-mail (CJF) protocola o MESMO tipo de ato: muda só quem colhe a etapa 2
        // (ingestor IMAP em vez do sweep). Cobrir só `FonteDuasEtapas` deixava o `certidao_trf`
        // gerando exatamente o órfão que esta flag existe para evitar — o PDF chega horas depois
        // sem pedido para casar e cai em quarentena como `sem_match`.
        $entregaEmail = $fonte instanceof \App\Services\Consultas\Contracts\FonteEntregaEmail;
        $atoNaOrigem = $duasEtapas || $entregaEmail;

        if ($atoNaOrigem) {
            $this->warn($duasEtapas
                ? '⚠️  FONTE DE 2 ETAPAS: a etapa 1 PROTOCOLA UM PEDIDO REAL no tribunal, em nome do alvo.'
                : '⚠️  ENTREGA POR E-MAIL: a chamada PROTOCOLA UM PEDIDO REAL e o PDF chega na caixa '
                    .'de sistema horas depois, em nome do alvo.');

            if (! $this->option('registrar-pedido')) {
                $this->warn('   Sem --registrar-pedido o protocolo fica ÓRFÃO (existe na origem, não no banco): '
                    .($duasEtapas
                        ? 'ninguém colhe a etapa 2 e o tribunal passa a recusar o próximo pedido por duplicidade.'
                        : 'o PDF chega na caixa de sistema sem pedido para casar e cai em quarentena (sem_match).'));
                $this->line('   Use: --registrar-pedido --user=<id> para o '
                    .($duasEtapas ? 'sweep certidoes:verificar-pedidos' : 'ingestor de e-mail').' assumir o pedido.');
            }

            // O que `registrarPedido()` exige é conferido AQUI, antes da chamada. Validar lá
            // dentro é validar tarde: o pedido já foi protocolado no tribunal em nome do alvo, e
            // "Pedido NÃO registrado (segue órfão)" descreve exatamente o dano que a flag existe
            // para evitar — com o agravante de o retro-pedido legítimo virar 620 billable.
            if ($this->option('registrar-pedido')) {
                if (($userId = (int) $this->option('user')) <= 0) {
                    $this->error('--registrar-pedido exige --user=<id>. Abortado ANTES da chamada paga.');

                    return self::FAILURE;
                }

                $noCadastro = \App\Models\Cliente::where('user_id', $userId)->where('documento', $docParam)->exists()
                    || \App\Models\Participante::where('user_id', $userId)->where('documento', $docParam)->exists();

                if (! $noCadastro) {
                    $this->error("Documento {$docParam} não está no cadastro do usuário {$userId} "
                        .'(nem cliente, nem participante). Abortado ANTES da chamada paga, cadastre o alvo e refaça.');

                    return self::FAILURE;
                }
            }
        }
        $this->line('Params enviados: '.json_encode($this->mascarar($params), JSON_UNESCAPED_UNICODE));
        if ($paga) {
            $this->line('Allowlist de teste cobre o documento? '.($coberto ? 'SIM' : 'NÃO: provider vai BLOQUEAR sem chamar'));
        }

        if ($paga && $allowlist === []) {
            $this->warn('Allowlist VAZIA: qualquer documento passa. Configure CONSULTAS_'
                .strtoupper($prefixo).'_TESTE_'.($cpf !== '' ? 'CPFS' : 'CNPJS').' para proteger o saldo.');
        }

        if (! $coberto) {
            $this->error('Documento fora da allowlist de teste, a chamada seria bloqueada sem testar nada. Abortado.');

            return self::FAILURE;
        }

        // Confirmação só quando há dinheiro em jogo. Perguntar numa origem gratuita treinaria o
        // operador a apertar "sim" no diálogo — justamente onde ele precisa parar e ler.
        if ($paga && ! $this->option('force') && ! $this->confirm('Prosseguir com a chamada paga?', false)) {
            $this->line('Abortado.');

            return self::SUCCESS;
        }

        $resp = $provider->consultar($slug, $params);

        // Grava o corpo INTEIRO antes de qualquer resumo. O sumário abaixo mostra só as chaves do
        // 1º item; coleções aninhadas (movimentações, audiências) e a ORDEM da relação só se leem
        // no cru. Reler o arquivo é grátis — repetir o smoke é outra consulta paga.
        if ($destino = (string) $this->option('dump')) {
            file_put_contents($destino, json_encode($resp->raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $this->line('JSON cru gravado em: '.$destino);
        }

        $this->newLine();
        $this->info('── Contrato cru ──');
        $this->line('status classificado: '.$resp->status);
        $this->line('code: '.$resp->httpCode);

        $raw = $resp->raw;
        // Cai no DTO quando o provedor não devolve `header` (é envelope do InfoSimples). Mostrar
        // `null` numa origem gratuita insinuaria "não se sabe se cobrou" — e sabe-se: não cobrou.
        $this->line('billable: '.json_encode($raw['header']['billable'] ?? $resp->billable));
        $this->line('price: '.json_encode($raw['header']['price'] ?? $resp->price));
        $this->line('code_message: '.json_encode($raw['code_message'] ?? null, JSON_UNESCAPED_UNICODE));
        $this->line('errors: '.json_encode($raw['errors'] ?? null, JSON_UNESCAPED_UNICODE));

        $data0 = $raw['data'][0] ?? null;
        if (is_array($data0)) {
            // Quantas entradas o `data` traz importa: os normalizadores leem SÓ o `data[0]`. Origem
            // que devolve 1 entrada por registro (em vez de 1 entrada com a lista dentro) subconta
            // silenciosamente — e num veredito de sanção subcontar é o mesmo erro do falso
            // "nada consta". O smoke é a única chance de ver isso sem pagar de novo.
            $totalData = count((array) ($raw['data'] ?? []));
            $this->line('data: '.$totalData.' entrada(s)'.($totalData > 1
                ? '  ⚠️  o normalizador lê só a [0]: conferir se a origem paginou por registro'
                : ''));
            $this->line('data[0] chaves: '.implode(', ', array_keys($data0)));

            // Lista de registros: o nome da chave sozinho não fecha o contrato — é preciso saber
            // os campos DE CADA item para montar `camposResumo()`. Sem isto o normalizador filtra
            // por palpite e a evidência do smoke pago se perde.
            foreach ($data0 as $chaveLista => $valor) {
                if (! is_array($valor) || $valor === [] || ! array_is_list($valor)) {
                    continue;
                }

                // Lista de ESCALARES (ex.: TJSP 2º grau devolve `lista_processos` como números
                // soltos) é tão comum quanto a lista de objetos, e confundir as duas produz
                // registro vazio no normalizador. Mostrar amostra em vez de só a contagem.
                $this->line(is_array($valor[0])
                    ? "data[0].{$chaveLista}: ".count($valor).' item(ns) | chaves do 1º: '
                        .implode(', ', array_keys($valor[0]))
                    : "data[0].{$chaveLista}: ".count($valor).' escalar(es) | amostra: '
                        .implode(' | ', array_map('strval', array_slice($valor, 0, 3))));
            }

            $this->line('site_receipt: '.json_encode($data0['site_receipt'] ?? ($raw['site_receipts'][0] ?? null)));
        } else {
            $this->line('data[0]: (vazio)');
        }

        $this->newLine();
        $this->info('── Normalizado pela Fonte ──');
        $this->line(json_encode($fonte->normalizar($raw, $resp->status), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        if ($atoNaOrigem && $resp->status === 'sucesso') {
            if (! $this->option('registrar-pedido')) {
                $this->warn('⚠️  Pedido PROTOCOLADO e NÃO registrado, anote a correlação acima (numero_pedido/'
                    .'data_pedido) ou ele fica órfão. Rode com --registrar-pedido --user=<id> da próxima vez.');
            } elseif ($duasEtapas) {
                $this->registrarPedido($fonte, $alvo, $raw, $docParam);
            } else {
                $this->registrarPedidoEmail($fonte, $alvo, $fonte->normalizar($raw, $resp->status), $docParam);
            }
        }

        return self::SUCCESS;
    }

    /**
     * Cria o `CertidaoPedido` da etapa 1 para o sweep `certidoes:verificar-pedidos` colher a etapa
     * 2 — mesmo caminho do lote real (`CertidaoPedidoService::criar`), sem lote e sem cobrança.
     *
     * O alvo é resolvido no CADASTRO do usuário e nunca inventado: o pedido é uma linha com dono,
     * e apontá-lo para um cliente errado colocaria certidão de terceiro na conta de alguém. Sem
     * cadastro correspondente, avisa e não grava — o operador ainda tem a correlação impressa.
     *
     * @param  array<string,mixed>  $alvo
     * @param  array<string,mixed>  $raw
     */
    private function registrarPedido(
        \App\Services\Consultas\Contracts\FonteDuasEtapas $fonte,
        array $alvo,
        array $raw,
        string $documento,
    ): void {
        $userId = (int) $this->option('user');

        // Guard defensivo: o caminho normal já barrou isto ANTES da chamada paga (ver o bloco
        // `$duasEtapas` em `handle`). Chegar aqui significa entrada nova para o método.
        if ($userId <= 0) {
            $this->error('--registrar-pedido exige --user=<id>. Pedido NÃO registrado (segue órfão).');

            return;
        }

        $cliente = \App\Models\Cliente::where('user_id', $userId)->where('documento', $documento)->first();
        $participante = $cliente
            ? null
            : \App\Models\Participante::where('user_id', $userId)->where('documento', $documento)->first();
        $registro = $cliente ?? $participante;

        if ($registro === null) {
            $this->error("Documento {$documento} não está no cadastro do usuário {$userId} "
                .'(nem cliente, nem participante). Pedido NÃO registrado, cadastre o alvo e refaça.');

            return;
        }

        $pedido = app(\App\Services\Consultas\CertidaoPedidoService::class)->criar(
            $fonte,
            $alvo,
            (array) ($raw['data'][0] ?? []),
            $userId,
            $cliente ? 'cliente' : 'participante',
            (int) $registro->getKey(),
            $documento,
            null, // sem lote: o smoke não cobra, então não há o que estornar
        );

        if ($pedido === null) {
            $this->error('A etapa 1 não devolveu as chaves de correlação que a fonte espera, '
                .'pedido NÃO registrado. Confira `extrairCorrelacao()` contra o dump.');

            return;
        }

        // 🔴 `proxima_verificacao_em` é UTC (Laravel e Postgres rodam em UTC por decisão de
        // projeto). Imprimir o valor cru aqui mandava o operador esperar "08:07" enquanto o
        // relógio dele marcava 05:07 — três horas de espera inventada. Quem lê é gente, então
        // passa por `HoraBr`, como todo o resto do que o produto imprime.
        $this->info("✓ CertidaoPedido #{$pedido->id} criado (estado={$pedido->estado}, "
            .'1ª verificação em '.\App\Support\HoraBr::de($pedido->proxima_verificacao_em).' (São Paulo)'
            .'). O sweep colhe a etapa 2.');
    }

    /**
     * Cria o `CertidaoPedido` da trilha de E-MAIL (CJF) — espelho de `ProcessarConsultaJob`, que
     * chama `criarEmail()` quando a fonte é `FonteEntregaEmail` e o bloco volta "Em andamento".
     *
     * O bloco é o NORMALIZADO da fonte, não `data[0]`: é dele que sai a correlação
     * (`correlacaoEmail()`), e é por ela que o ingestor IMAP casa o PDF que chega horas depois.
     * Sem esta linha o e-mail cai em `certidao_emails_quarentena` como `sem_match`.
     *
     * @param  array<string,mixed>  $alvo
     * @param  array<string,mixed>  $normalizado
     */
    private function registrarPedidoEmail(
        \App\Services\Consultas\Contracts\FonteEntregaEmail $fonte,
        array $alvo,
        array $normalizado,
        string $documento,
    ): void {
        $userId = (int) $this->option('user');
        $cliente = \App\Models\Cliente::where('user_id', $userId)->where('documento', $documento)->first();
        $participante = $cliente
            ? null
            : \App\Models\Participante::where('user_id', $userId)->where('documento', $documento)->first();
        $registro = $cliente ?? $participante;

        // Guard defensivo: o bloco pré-chamada já barrou os dois casos antes de gastar dinheiro.
        if ($userId <= 0 || $registro === null) {
            $this->error('--registrar-pedido exige --user=<id> com o alvo no cadastro. '
                .'Pedido NÃO registrado (o PDF do CJF vai cair em quarentena).');

            return;
        }

        // A fonte pode devolver o bloco na raiz ou sob a própria chave — o normalizado do lote é
        // indexado por fonte, e é essa forma que o `ProcessarConsultaJob` passa ao serviço.
        $bloco = (array) ($normalizado[$fonte->chave()] ?? $normalizado);

        $pedido = app(\App\Services\Consultas\CertidaoPedidoService::class)->criarEmail(
            $fonte,
            $alvo,
            $bloco,
            $userId,
            $cliente ? 'cliente' : 'participante',
            (int) $registro->getKey(),
            $documento,
            null, // sem lote: o smoke não cobra, então não há o que estornar
        );

        if ($pedido === null) {
            $this->error('A fonte não devolveu chaves de correlação de e-mail, pedido NÃO registrado. '
                .'Confira `correlacaoEmail()` contra o dump.');

            return;
        }

        $this->info("✓ CertidaoPedido #{$pedido->id} criado na trilha de E-MAIL (estado={$pedido->estado}). "
            .'O ingestor IMAP casa o PDF quando ele chegar.');
    }

    /**
     * Roda o cadastro grátis (minhareceita) e injeta no alvo os campos autoritativos que as
     * fontes seguintes consomem — igual ao ProcessarConsultaJob. Falha do cadastro não aborta
     * o smoke (só não injeta).
     *
     * @param  array<string,mixed>  $alvo
     * @return array<string,mixed>
     */
    private function injetarCadastro(array $alvo, string $cnpj): array
    {
        $provider = app(\App\Services\Consultas\Providers\MinhaReceitaProvider::class);
        $resp = $provider->consultar('', ['cnpj' => $cnpj]);

        if ($resp->status !== 'sucesso') {
            $this->warn("--com-cadastro: minhareceita não respondeu ({$resp->status}); alvo segue sem enriquecimento.");

            return $alvo;
        }

        $dados = (new \App\Services\Consultas\Fontes\CadastroFonte($provider))->normalizar($resp->raw, $resp->status);
        $end = (array) ($dados['endereco'] ?? []);

        // Só preenche o que ainda não veio por --option (option explícita vence).
        $alvo += array_filter([
            'uf' => $end['uf'] ?? null,
            'municipio' => $end['municipio'] ?? null,
            'razao_social' => $dados['razao_social'] ?? null,
            'nome' => $dados['razao_social'] ?? null,
            'data_inicio_atividade' => $dados['data_inicio_atividade'] ?? null,
            'data_abertura_empresa' => $dados['data_inicio_atividade'] ?? null,
            'matriz_filial' => $dados['matriz_filial'] ?? null,
            // Endereço do imóvel (AVCB da PM-SP). Espelha `ProcessarConsultaJob`: logradouro COM o
            // tipo e o número em `numero_endereco`. Sem isto o smoke não reproduz produção — a
            // fonte ficaria INDISPONÍVEL aqui e funcionaria no lote real.
            'logradouro' => trim(($end['tipo_logradouro'] ?? '').' '.($end['logradouro'] ?? '')) ?: null,
            'numero_endereco' => isset($end['numero']) ? (string) $end['numero'] : null,
        ], fn ($v) => $v !== null && $v !== '');

        $this->line('--com-cadastro: injetado uf='.($alvo['uf'] ?? '?')
            .' municipio='.($alvo['municipio'] ?? '?')
            .' endereco='.($alvo['logradouro'] ?? '?').', '.($alvo['numero_endereco'] ?? '?')
            .' abertura='.($alvo['data_inicio_atividade'] ?? '?'));

        return $alvo;
    }

    /**
     * Mascara dados sensíveis nos params ecoados no terminal: CPF (alvo/solicitante) e QUALQUER
     * chave de credencial (login_senha, pkcs12_pass...). As fontes GOV.BR injetam login_cpf +
     * login_senha — sem isto a senha gov.br de sistema apareceria em texto puro no terminal/logs.
     */
    private function mascarar(array $params): array
    {
        foreach (['cpf', 'login_cpf', 'cpf_solicitante'] as $chaveCpf) {
            if (isset($params[$chaveCpf])) {
                $d = preg_replace('/\D/', '', (string) $params[$chaveCpf]);
                $params[$chaveCpf] = strlen($d) === 11 ? '*******'.substr($d, -4) : $params[$chaveCpf];
            }
        }

        // Credenciais/segredos: nunca ecoar o valor. Casa por substring do nome da chave.
        foreach ($params as $chave => $valor) {
            if (is_string($chave) && preg_match('/senha|pass|secret|token|pkcs12/i', $chave)) {
                $params[$chave] = $valor === null || $valor === '' ? $valor : '***';
            }
        }

        return $params;
    }
}
