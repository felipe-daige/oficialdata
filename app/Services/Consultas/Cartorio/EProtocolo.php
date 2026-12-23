<?php

namespace App\Services\Consultas\Cartorio;

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\SaldoService;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Documento;
use App\Support\Onr\AnexosOnr;
use App\Support\Uf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * e-Protocolo do RI Digital: apresentar um TÍTULO ao cartório para registro ou exame e cálculo. Preço da cotação =
 * prenotação que a confirmação do ONR mostra + a taxa da cadeia dominial (Felipe, 02/12/2026, "por família").
 * Robô e medição: `docker/rpa-onr/src/onr/ridigital/ep-pedido.js` e docs/provedores/onr/produtos-novos.md.
 *
 * 🔴 Páginas 2 a 4 do ONR nunca vistas (Felipe, 04/12/2026: "robô direto, se der problema consertamos"): a cotação já
 * cria o rascunho no ONR (sem custo) com os dados e o título REAIS do cliente, e qualquer tela diferente para o pedido
 * antes de pagar, com a tela guardada. Depois do protocolo, o cartório analisa e pode pedir exigências ou o pagamento do
 * registro. Desde 06/12/2026 o robô LÊ a situação na listagem do ONR a cada {@see self::ACOMPANHAR_A_CADA_HORAS} horas
 * ({@see self::atualizarStatus()}) e avisa a equipe a cada mudança; responder exigência e pagar o registro seguem com a
 * equipe (o pedido fica `ep_protocolado` até o registro ou o cancelamento no cartório).
 */
class EProtocolo
{
    public const TIPO = 'registradores_eprotocolo';

    public const COTANDO = 'ep_cotando';

    public const COTADA = 'ep_cotada';

    public const ENVIANDO = 'ep_enviando';

    public const PROTOCOLADO = 'ep_protocolado';

    public const CANCELADA = 'ep_cancelada';

    /** Versão antiga do e-Protocolo (AC, AP, DF e RO só na nova, que não medimos). */
    public const UFS = ['AL', 'AM', 'BA', 'CE', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    public const TIPOS_DOC = [
        '1' => 'Escritura pública', '2' => 'Instrumento particular', '4' => 'Instrumento particular com força de escritura pública',
        '5' => 'Ordens judiciais e administrativas', '6' => 'Instrumento particular de cancelamento de garantias', '7' => 'Requerimento de averbação',
        '14' => 'Cancelamento de indisponibilidade', '18' => 'Cancelamento de ordens judiciais e administrativas', '9' => 'Parcelamento do solo/loteamento',
        '10' => 'Incorporação/especificação', '11' => 'Retificação administrativa', '12' => 'Usucapião extrajudicial', '13' => 'Reurb',
    ];

    public const SERVICOS = ['1' => 'Registro ou averbação', '2' => 'Exame e cálculo'];

    public const SITEKEY = '6Lf36p0lAAAAAPMFeQUMdI1OnjvxanEXI_jbD9bN';

    /** Intervalo entre leituras da listagem do ONR depois do protocolo. */
    public const ACOMPANHAR_A_CADA_HORAS = 3;

    /** Código de estado do RI Digital (o mesmo `Estado:txtEstado` da Certidão Digital, medido em 2026-10-13). */
    private const UF_ONR = ['AC' => 1, 'AL' => 2, 'AM' => 3, 'AP' => 4, 'BA' => 5, 'CE' => 6, 'DF' => 7, 'ES' => 8, 'GO' => 9, 'MA' => 10,
        'MG' => 11, 'MS' => 12, 'MT' => 13, 'PA' => 14, 'PB' => 15, 'PE' => 16, 'PI' => 17, 'PR' => 18, 'RJ' => 19, 'RN' => 20, 'RO' => 21,
        'RR' => 22, 'RS' => 23, 'SC' => 24, 'SE' => 25, 'SP' => 26, 'TO' => 27];

    public const TAXA_DE = PrecoOnr::CADEIA;

    public const VALIDADE_COTACAO_MIN = 60;

    public static function habilitadaPara(?User $ator): bool
    {
        if ($ator === null || ! config('consultas.registradores.eprotocolo.habilitado', false)) {
            return false;
        }

        return ! config('consultas.registradores.eprotocolo.somente_admin', true) || (bool) $ator->is_admin;
    }

    public static function urlPagina(string $uf): string
    {
        return 'https://ridigital.org.br/eProtocolo/frm_cadastro_contrato.aspx?UF='.(self::UF_ONR[$uf] ?? 0).'&convenio=0&xml=0&idc=&r=&agb=&req=0';
    }

    /** @param  array<string, mixed>  $dados */
    public function pedirCotacao(User $ator, array $dados, ?string $canal = null): CertidaoPedido
    {
        // `canal = api` (API pública, 07/12/2026): preço do canal API e lote de origem `api`.
        $canal = $canal === MargemOnrResolver::CANAL_API ? $canal : null;
        $this->exigir(self::habilitadaPara($ator), 'O protocolo eletrônico ainda não está disponível.');
        $dono = $ator->accountOwner();
        [$uf, $municipio, $cartorio, $servico, $tipo, $dataTitulo, $livro, $folhas, $outorgantes, $outorgados, $tabeliao, $anexo] = $this->validados($dono, $dados);
        $empresa = app(GarantirEmpresaPropria::class)->execute($dono);
        $documentoEmpresa = Documento::normalizar((string) ($empresa?->documento ?? ''));
        $this->exigir($empresa !== null && $documentoEmpresa !== '', 'Cadastre o CPF ou CNPJ da sua empresa antes de pedir.');

        return DB::transaction(function () use ($dono, $ator, $uf, $municipio, $cartorio, $servico, $tipo, $dataTitulo, $livro, $folhas, $outorgantes, $outorgados, $tabeliao, $anexo, $empresa, $documentoEmpresa, $canal) {
            $p = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $empresa->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $documentoEmpresa,
                'tipo' => self::TIPO, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'estado' => self::COTANDO, 'tentativas' => 0,
                'alvo_contexto' => ['uf' => $uf, 'municipio' => $municipio, 'cartorio' => $cartorio, 'servico' => $servico, 'tipo_documento' => $tipo,
                    'data_titulo' => $dataTitulo, 'livro' => $livro, 'folhas' => $folhas, 'outorgantes' => $outorgantes, 'outorgados' => $outorgados,
                    'tabeliao' => $tabeliao, 'anexo' => $anexo],
                'correlacao' => array_filter(['chave_idempotencia' => (string) Str::uuid(), 'solicitado_por' => $ator->id, 'canal' => $canal],
                    fn ($v) => $v !== null),
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarEProtocoloJob::dispatch($p->id, 'cotar'));

            return $p;
        });
    }

    /**
     * Cotação pedida por parceiro isento (Ficha do Imóvel, 09/12/2026), como as certidões por tipo: o requerente é o
     * solicitante que o parceiro informa (sem ele, a cotação nasce sem requerente); o título sobe em `/v1/anexos` com o
     * token do parceiro; a marca `correlacao.parceiro` muda o preço (o do Gratuito), a confirmação (sem débito) e o
     * estorno (sem saldo: quem devolve ao cliente é o parceiro).
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     */
    public function pedirCotacaoParceiro(Account $conta, array $dados, array $solicitante = [], ?string $referencia = null): CertidaoPedido
    {
        $dono = $conta->owner;
        $this->exigir($dono !== null && self::habilitadaPara($dono), 'O protocolo eletrônico ainda não está disponível.');
        [$uf, $municipio, $cartorio, $servico, $tipo, $dataTitulo, $livro, $folhas, $outorgantes, $outorgados, $tabeliao, $anexo] = $this->validados($dono, $dados);
        [$documento, $ref] = $solicitante === [] ? ['', ['tipo' => 'cliente', 'id' => null]] : $this->requerente($dono, $solicitante);

        return DB::transaction(function () use ($conta, $dono, $uf, $municipio, $cartorio, $servico, $tipo, $dataTitulo, $livro, $folhas, $outorgantes, $outorgados, $tabeliao, $anexo, $documento, $ref, $referencia) {
            $p = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $ref['tipo'] === 'cliente' ? $ref['id'] : null,
                'participante_id' => $ref['tipo'] === 'participante' ? $ref['id'] : null, 'alvo_tipo' => $ref['tipo'], 'alvo_documento' => $documento,
                'tipo' => self::TIPO, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'estado' => self::COTANDO, 'tentativas' => 0,
                'alvo_contexto' => ['uf' => $uf, 'municipio' => $municipio, 'cartorio' => $cartorio, 'servico' => $servico, 'tipo_documento' => $tipo,
                    'data_titulo' => $dataTitulo, 'livro' => $livro, 'folhas' => $folhas, 'outorgantes' => $outorgantes, 'outorgados' => $outorgados,
                    'tabeliao' => $tabeliao, 'anexo' => $anexo],
                'correlacao' => ['chave_idempotencia' => (string) Str::uuid(), 'solicitado_por' => $dono->id,
                    'parceiro' => ['conta' => (int) $conta->id, 'referencia' => $referencia, 'isento' => true]],
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarEProtocoloJob::dispatch($p->id, 'cotar')->onQueue(config('api.relatorios.fila')));

            return $p;
        });
    }

    /**
     * Confirmação do parceiro isento: abre o envio sem débito, num lote a R$ 0 de origem `parceiro` com o resumo do
     * documento. A prenotação que subiu acima de `$emolumentoMax` recusa antes de qualquer ato.
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     */
    public function confirmarParceiro(CertidaoPedido $pedido, Account $conta, string $versao, string $referencia, float $emolumentoMax, array $solicitante = []): CertidaoPedido
    {
        return DB::transaction(function () use ($pedido, $conta, $versao, $referencia, $emolumentoMax, $solicitante) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', (int) $conta->owner_user_id)->where('tipo', self::TIPO)
                ->where('correlacao->parceiro->conta', (int) $conta->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (isset($c['confirmado_em'])) {
                return $p;
            }
            $this->exigir(self::habilitadaPara($conta->owner), 'O protocolo eletrônico ainda não está disponível.');
            $this->exigir($p->estado === self::COTADA, 'Não há preço para confirmar.');
            $this->exigir(hash_equals((string) ($c['versao'] ?? ''), $versao), 'O preço mudou. Confira o valor atualizado antes de confirmar.');
            $this->exigir(! $this->vencida($p), 'O preço venceu. Peça de novo para ver o valor atualizado.');
            $ctx = (array) $p->alvo_contexto;
            $emolumento = round((float) $ctx['preco']['emolumento'], 2);
            $this->exigir($emolumento <= round($emolumentoMax, 2), 'O valor do cartório subiu: era '.round($emolumentoMax, 2).', agora é '.$emolumento.'.');
            if ($p->alvo_documento === '' || $solicitante !== []) {
                [$documento, $ref] = $this->requerente($conta->owner, $solicitante);
                $p->fill(['alvo_documento' => $documento, 'alvo_tipo' => $ref['tipo'], 'cliente_id' => $ref['tipo'] === 'cliente' ? $ref['id'] : null,
                    'participante_id' => $ref['tipo'] === 'participante' ? $ref['id'] : null]);
            }
            $lote = ConsultaLote::create([
                'user_id' => $p->user_id, 'cliente_id' => $p->cliente_id, 'plano_id' => null,
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => 0, 'tab_id' => 'doc-'.$referencia, 'fontes_selecionadas' => [self::TIPO], 'origem' => ConsultaLote::ORIGEM_PARCEIRO,
                'resultado_resumo' => ['documento_parceiro' => ['referencia' => $referencia, 'doc' => 'eprotocolo', 'chave' => self::TIPO, 'preco' => [
                    'taxa' => round((float) $ctx['preco']['taxa_servico'], 2), 'execucao' => 0.0, 'emolumento' => $emolumento,
                    'total' => round((float) $ctx['preco']['total'], 2),
                ]]],
            ]);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $p->cliente_id, 'participante_id' => $p->participante_id, 'alvo_tipo' => $p->alvo_tipo,
                'alvo_documento' => $p->alvo_documento, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [self::TIPO => ['status_consulta' => 'ENVIANDO', 'mensagem' => 'Enviando o título ao cartório.']],
            ]);
            $c['confirmado_em'] = now()->toIso8601String();
            $c['confirmado_por'] = (int) $conta->owner_user_id;
            $c['ep_fase'] = 'preparacao';
            $c['parceiro']['referencia'] = $referencia;
            $p->update(['estado' => self::ENVIANDO, 'consulta_lote_id' => $lote->id, 'correlacao' => $c]);
            if (app(\App\Services\Api\TetoCartorioParceiro::class)->cartorio($conta, $p, $emolumento, \App\Jobs\AndarEProtocoloJob::class)) {
                return $p;
            }
            DB::afterCommit(fn () => \App\Jobs\AndarEProtocoloJob::dispatch($p->id, 'enviar')->onQueue(config('api.relatorios.fila')));

            return $p;
        });
    }

    /** A cotação foi feita com estes dados? (o parceiro adota a cotação que mostrou ao cliente dele) */
    public function mesmosDados(CertidaoPedido $p, User $dono, array $dados): bool
    {
        try {
            $v = $this->validados($dono, $dados);
        } catch (ValidationException) {
            return false;
        }
        $ctx = (array) $p->alvo_contexto;
        $chaves = ['uf', 'municipio', 'cartorio', 'servico', 'tipo_documento', 'data_titulo', 'livro', 'folhas', 'outorgantes', 'outorgados', 'tabeliao'];

        return $p->tipo === self::TIPO && array_combine($chaves, array_slice($v, 0, 11)) == array_intersect_key($ctx, array_flip($chaves))
            && ($ctx['anexo']['sha256'] ?? null) === ($v[11]['sha256'] ?? null);
    }

    /**
     * Quem pede o protocolo pelo parceiro, cadastrado na conta parceira como na API de documentos.
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     * @return array{0: string, 1: array{tipo: string, id: int}}
     */
    private function requerente(User $dono, array $solicitante): array
    {
        $documento = Documento::normalizar((string) ($solicitante['documento'] ?? ''));
        $this->exigir(Documento::valido($documento), 'Confira o CPF ou CNPJ de quem pede o protocolo.');
        $nome = trim((string) ($solicitante['nome'] ?? ''));

        return [$documento, app(\App\Services\Relatorios\AlvoRelatorio::class)->resolver($dono, $documento, strlen($documento) === 11 ? 'PF' : 'PJ',
            $nome !== '' ? $nome : null, 'Solicitante do documento do imóvel')];
    }

    /**
     * Validação comum da tela e do parceiro: estado da versão do e-Protocolo, cidade e cartório do rol, serviço, título,
     * partes, tabelionato na escritura pública e o título em PDF guardado pela conta.
     *
     * @return array{0: string, 1: string, 2: int, 3: string, 4: string, 5: string, 6: string, 7: string, 8: list<array<string, string>>, 9: list<array<string, string>>, 10: ?array<string, mixed>, 11: array<string, mixed>}
     */
    private function validados(User $dono, array $dados): array
    {
        $this->exigir(! ExigeDeposito::bloqueada('registradores_certidao', $dono->id), ExigeDeposito::MOTIVO);
        $uf = Uf::normalizar((string) ($dados['uf'] ?? ''));
        $this->exigir(in_array($uf, self::UFS, true), 'O protocolo eletrônico atende só estes estados: '.implode(', ', self::UFS).'.');
        $municipio = PesquisaQualificada::municipioDoRol($uf, (string) ($dados['municipio'] ?? ''));
        $this->exigir($municipio !== null, 'Escolha uma cidade da lista.');
        $cartorio = (int) ($dados['cartorio'] ?? 0);
        $this->exigir(array_key_exists($cartorio, PesquisaQualificada::cartoriosDaCidade($uf, $municipio)), 'Escolha um cartório da lista desta cidade.');
        $servico = (string) ($dados['servico'] ?? '');
        $this->exigir(array_key_exists($servico, self::SERVICOS), 'Escolha o tipo de serviço.');
        $tipo = (string) ($dados['tipo_documento'] ?? '');
        $this->exigir(array_key_exists($tipo, self::TIPOS_DOC), 'Escolha o tipo do título.');
        $dataTitulo = self::data((string) ($dados['data_titulo'] ?? ''));
        $this->exigir($dataTitulo !== null, 'Informe a data do título (dd/mm/aaaa, não futura).');
        $livro = self::curto($dados['livro'] ?? '', 20);
        $folhas = self::curto($dados['folhas'] ?? '', 20);
        $this->exigir($livro !== null && $folhas !== null, 'Livro e folhas: até 20 caracteres, sem ";" ou "|".');
        $outorgantes = self::partes((array) ($dados['outorgantes'] ?? []));
        $outorgados = self::partes((array) ($dados['outorgados'] ?? []));
        $this->exigir($outorgantes !== null && $outorgados !== null, 'Confira as partes: CPF ou CNPJ válido e nome de cada uma.');
        $tabeliao = null;
        if ($tipo === '1') {
            $this->exigir($outorgantes !== [] && $outorgados !== [], 'Na escritura pública, informe ao menos um vendedor e um comprador.');
            $t = (array) ($dados['tabeliao'] ?? []);
            $tabeliao = ['data_lavratura' => self::data((string) ($t['data_lavratura'] ?? '')), 'livro' => self::curto($t['livro'] ?? '', 20),
                'folha' => self::curto($t['folha'] ?? '', 20), 'cns' => preg_match('/^\d{0,8}$/', (string) ($t['cns'] ?? '')) === 1 ? (string) ($t['cns'] ?? '') : null,
                'uf' => Uf::normalizar((string) ($t['uf'] ?? '')), 'comarca' => self::curto($t['comarca'] ?? '', 100),
                'cidade' => self::curto($t['cidade'] ?? '', 100), 'nome' => self::curto($t['nome'] ?? '', 100)];
            $this->exigir($tabeliao['data_lavratura'] !== null && Uf::valida($tabeliao['uf']) && filled($tabeliao['nome'])
                && ! in_array(null, $tabeliao, true), 'Na escritura pública, informe o tabelionato: data da lavratura, estado e nome ou número.');
        }
        $anexo = AnexosOnr::pdfDaConta($dono, (string) ($dados['titulo'] ?? ''));
        $this->exigir($anexo !== null, 'Envie o título em PDF.');

        return [$uf, $municipio, $cartorio, $servico, $tipo, $dataTitulo, $livro, $folhas, $outorgantes, $outorgados, $tabeliao, $anexo];
    }

    public function registrarCotacao(CertidaoPedido $pedido, array $preparo): void
    {
        DB::transaction(function () use ($pedido, $preparo) {
            $p = $this->travar($pedido);
            if ($p->estado !== self::COTANDO) {
                return;
            }
            $valor = round((float) ($preparo['valor'] ?? 0), 2);
            if (($preparo['estado'] ?? '') !== 'SUCESSO' || $valor <= 0) {
                $motivo = match ($preparo['estado'] ?? '') {
                    'CIDADE_INDISPONIVEL', 'CARTORIO_INDISPONIVEL' => 'Este cartório não recebe protocolo eletrônico pelo ONR. Nada foi cobrado.',
                    'DADOS_RECUSADOS' => 'O ONR não aceitou os dados do título: '.Str::limit((string) ($preparo['mensagem'] ?? 'confira e tente de novo'), 200).' Nada foi cobrado.',
                    default => 'Não foi possível obter o valor da prenotação agora. Nada foi cobrado; a equipe foi avisada.',
                };
                $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $motivo, 'concluido_em' => now()]);

                return;
            }
            $ctx = (array) $p->alvo_contexto;
            $ctx['cotacao'] = ['valor' => $valor];
            // Parceiro isento: o preço do Gratuito (user 0), nunca o plano da conta parceira.
            $ctx['preco'] = PrecoOnr::detalhar(self::TAXA_DE, $valor, 0.0,
                ['user_id' => isset($p->correlacao['parceiro']) ? 0 : $p->user_id] + (self::doCanalApi($p) ? ['canal' => MargemOnrResolver::CANAL_API] : []));
            $ctx['cotada_em'] = now()->toIso8601String();
            $c = (array) $p->correlacao;
            $c['versao'] = (string) Str::uuid();
            $p->update(['estado' => self::COTADA, 'alvo_contexto' => $ctx, 'correlacao' => $c]);
        });
    }

    public function falharCotacao(CertidaoPedido $pedido, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $motivo) {
            $p = $this->travar($pedido);
            if ($p->estado === self::COTANDO) {
                $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => Str::limit($motivo, 400), 'concluido_em' => now()]);
            }
        });
    }

    public function vencida(CertidaoPedido $p): bool
    {
        $em = $p->alvo_contexto['cotada_em'] ?? null;

        return $em === null || \Carbon\Carbon::parse($em)->addMinutes(self::VALIDADE_COTACAO_MIN)->isPast();
    }

    public function confirmar(CertidaoPedido $pedido, User $ator, string $versao): CertidaoPedido
    {
        $dono = $ator->accountOwner();

        return DB::transaction(function () use ($pedido, $ator, $dono, $versao) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', $dono->id)->where('tipo', self::TIPO)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (isset($c['confirmado_em'])) {
                return $p;
            }
            $this->exigir(self::habilitadaPara($ator), 'O protocolo eletrônico ainda não está disponível.');
            $this->exigir($p->estado === self::COTADA, 'Não há preço para confirmar.');
            $this->exigir(hash_equals((string) ($c['versao'] ?? ''), $versao), 'O preço mudou. Confira o valor atualizado antes de confirmar.');
            $this->exigir(! $this->vencida($p), 'O preço venceu. Peça de novo para ver o valor atualizado.');
            $ctx = (array) $p->alvo_contexto;
            $total = (float) $ctx['preco']['total'];
            $valor = (float) $ctx['preco']['emolumento'];
            $saldo = app(SaldoService::class);
            $this->exigir($saldo->hasEnough($dono, $total), $saldo->motivoIndisponibilidade($dono, $total) ?? 'Saldo insuficiente.');
            $this->exigir($saldo->saldoProprioSuficiente($dono, $total, $valor), $saldo->motivoSaldoProprio());
            $lote = ConsultaLote::create([
                'user_id' => $dono->id, 'cliente_id' => $p->cliente_id, 'plano_id' => null,
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => $total, 'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => [self::TIPO],
                'origem' => self::doCanalApi($p) ? 'api' : 'web',
            ]);
            $this->exigir((bool) $saldo->debitar($dono, $total, 'consulta_lote', 'Protocolo eletrônico #'.$p->id, $lote, parcelaSemCortesia: $valor),
                'Não foi possível debitar o saldo.');
            // Volume do mês (07/12/2026): o ato pago ocupa uma posição no contador do cartório.
            $c['volume_registro_id'] = app(\App\Services\Consultas\VolumeMensal::class)
                ->registrar($dono, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, self::TIPO, 'pedido:'.$p->id, (int) $lote->id);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $p->cliente_id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $p->alvo_documento,
                'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [self::TIPO => ['status_consulta' => 'ENVIANDO', 'mensagem' => 'Enviando o título ao cartório.']],
            ]);
            $c['confirmado_em'] = now()->toIso8601String();
            $c['confirmado_por'] = $ator->id;
            $c['ep_fase'] = 'preparacao';
            $p->update(['estado' => self::ENVIANDO, 'consulta_lote_id' => $lote->id, 'correlacao' => $c]);
            DB::afterCommit(fn () => \App\Jobs\AndarEProtocoloJob::dispatch($p->id, 'enviar'));

            return $p;
        });
    }

    public static function doCanalApi(CertidaoPedido $p): bool
    {
        return ($p->correlacao['canal'] ?? null) === MargemOnrResolver::CANAL_API;
    }

    public function cancelar(CertidaoPedido $pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $p = $this->travar($pedido);
            $this->exigir(in_array($p->estado, [self::COTANDO, self::COTADA], true), 'Pedido já confirmado: fale com a equipe se precisar de ajuda.');
            $p->update(['estado' => self::CANCELADA, 'concluido_em' => now()]);
        });
    }

    /** Devolve uma vez. Antes da fase `envio` nada foi ao ONR; depois dela, só com prova. */
    public function estornarSemAto(CertidaoPedido $pedido, string $motivo, bool $comProva = false): bool
    {
        return DB::transaction(function () use ($pedido, $motivo, $comProva) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || isset($c['numero_pedido']) || ($c['ep_conferencia_humana'] ?? false)
                || ($c['ep_estornado'] ?? false) || (! $comProva && ($c['ep_fase'] ?? '') !== 'preparacao')) {
                return false;
            }
            $total = (float) (((array) $p->alvo_contexto)['preco']['total'] ?? 0);
            $ja = SaldoTransacao::where('source_type', CertidaoPedido::class)->where('source_id', $p->id)->where('type', 'consulta_refund')->exists();
            // Parceiro isento não pagou nada aqui: quem devolve ao cliente dele é o parceiro, pelo acompanhamento.
            if ($total > 0 && ! $ja && $p->user && ! isset($c['parceiro'])) {
                app(SaldoService::class)->add($p->user, $total, 'consulta_refund', 'Protocolo eletrônico #'.$p->id.' não enviado ao cartório', $p);
            }
            // Volume do mês (07/12/2026): o ato devolvido libera a posição.
            app(\App\Services\Consultas\FranquiaCota::class)->estornarRegistro($c['volume_registro_id'] ?? null);
            $c['ep_estornado'] = true;
            $c['ep_motivo'] = Str::limit($motivo, 300);
            $mensagem = 'Não foi possível enviar o título ao cartório e nada foi cobrado por ele. O valor voltou ao seu saldo.';
            $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $mensagem, 'concluido_em' => now(), 'correlacao' => $c]);
            $this->atualizarCard($p, 'CANCELADO', $mensagem);

            return true;
        });
    }

    public function registrarProtocolo(CertidaoPedido $pedido, string $protocolo): void
    {
        $protocolo = strtoupper(trim($protocolo));
        if (preg_match('/^[A-Z]{0,3}\d{5,15}[A-Z]?$/', $protocolo) !== 1) {
            throw new \LogicException('Protocolo do e-Protocolo fora do formato.');
        }
        DB::transaction(function () use ($pedido, $protocolo) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['eprotocolo:protocolo:'.$protocolo]);
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            $atual = $c['numero_pedido'] ?? null;
            if ($atual !== null && $atual !== $protocolo) {
                throw new \LogicException('Protocolo gravado não pode ser substituído.');
            }
            if ($atual === null && CertidaoPedido::whereKeyNot($p->id)->where('tipo', self::TIPO)->where('correlacao->numero_pedido', $protocolo)->exists()) {
                throw new \LogicException('Protocolo do e-Protocolo já pertence a outro pedido.');
            }
            if ($atual !== null) {
                return;
            }
            $this->exigir($p->estado === self::ENVIANDO, 'Pedido fora do envio não recebe protocolo.');
            $ctx = (array) $p->alvo_contexto;
            $c['numero_pedido'] = $protocolo;
            $c['ep_fase'] = 'confirmado';
            $c['protocolado_em'] = now()->toIso8601String();
            if (! ($c['ep_custo_registrado'] ?? false)) {
                ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'emolumento/'.self::TIPO.'/'.$c['chave_idempotencia'],
                    'fonte_chave' => self::TIPO, 'custo_reais' => (float) ($ctx['preco']['emolumento'] ?? 0),
                    'account_id' => Account::where('owner_user_id', $p->user_id)->value('id'),
                    'preco_cliente_reais' => $ctx['preco']['total'] ?? null, 'billable' => true, 'code' => 200,
                    'status' => 'estimado', 'consulta_lote_id' => $p->consulta_lote_id, 'origem' => 'consulta', 'created_at' => now()]);
                $c['ep_custo_registrado'] = true;
            }
            $p->update(['estado' => self::PROTOCOLADO, 'correlacao' => $c, 'erro' => null, 'solicitado_em' => now(),
                'proxima_verificacao_em' => now()->addHour()]);
            $this->atualizarCard($p, 'PROTOCOLADO', 'Título prenotado no cartório, protocolo '.$protocolo.'. O cartório analisa e pode pedir exigências ou o pagamento do registro; a equipe acompanha e avisa.');
        });
    }

    /**
     * Uma linha da listagem do ONR para o protocolo (status medido no filtro em 06/12/2026). Grava a situação, agenda a
     * próxima leitura e encerra o acompanhamento no registro ou no cancelamento da prenotação.
     *
     * @param  array{status?: mixed, pagamentos?: mixed, nota_exigencia?: mixed, mensagem?: mixed}  $linha
     * @return bool `true` quando a situação mudou
     */
    public function atualizarStatus(CertidaoPedido $pedido, array $linha): bool
    {
        return DB::transaction(function () use ($pedido, $linha) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::PROTOCOLADO || ($c['ep_final'] ?? false)) {
                return false;
            }
            $status = Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) ($linha['status'] ?? ''))), 80, '');
            $mudou = $status !== '' && $status !== ($c['status_onr'] ?? null);
            if ($status !== '') {
                $c['status_onr'] = $status;
            }
            $c['status_em'] = now()->toIso8601String();
            $c['ep_sinais'] = ['pagamentos' => (bool) ($linha['pagamentos'] ?? false), 'nota_exigencia' => (bool) ($linha['nota_exigencia'] ?? false),
                'mensagem' => (bool) ($linha['mensagem'] ?? false)];
            $final = self::situacao($status) === 'registrado' || self::situacao($status) === 'cancelado';
            if ($final) {
                $c['ep_final'] = true;
            }
            $p->update(['correlacao' => $c, 'proxima_verificacao_em' => $final ? null : now()->addHours(self::ACOMPANHAR_A_CADA_HORAS),
                'concluido_em' => $final ? now() : $p->concluido_em]);
            if ($mudou) {
                $this->atualizarCard($p, match (self::situacao($status)) {
                    'registrado' => 'CONCLUIDO', 'cancelado' => 'ENCERRADO', default => 'PROTOCOLADO',
                }, self::mensagemDaSituacao($status));
            }

            return $mudou;
        });
    }

    /** A situação do ONR em poucas famílias: `exigencia`, `pagamento`, `registrado`, `cancelado`, `devolvido` ou `andamento`. */
    public static function situacao(?string $status): string
    {
        $s = mb_strtolower((string) $status);

        return match (true) {
            str_contains($s, 'exig') => 'exigencia',
            str_contains($s, 'aguardando pagamento') => 'pagamento',
            str_contains($s, 'registrado') || str_contains($s, 'averbado') => 'registrado',
            str_contains($s, 'finalizado sem') || str_contains($s, 'prenotação cancelada') => 'cancelado',
            str_contains($s, 'devolvido') => 'devolvido',
            default => 'andamento',
        };
    }

    private static function mensagemDaSituacao(string $status): string
    {
        return match (self::situacao($status)) {
            'exigencia' => 'O cartório emitiu nota de exigência: é preciso corrigir ou completar o título. A equipe já foi avisada e fala com você.',
            'pagamento' => 'O cartório calculou as custas do registro e aguarda o pagamento. A equipe já foi avisada e fala com você.',
            'registrado' => 'Registro concluído no cartório.',
            'cancelado' => 'A prenotação foi cancelada e o cartório encerrou sem registrar. A equipe já foi avisada e fala com você.',
            'devolvido' => 'O cartório devolveu o título. A equipe já foi avisada e fala com você.',
            default => 'No cartório: '.$status.'.',
        };
    }

    public function marcarConferenciaHumana(CertidaoPedido $pedido, string $detalhe): bool
    {
        return DB::transaction(function () use ($pedido, $detalhe) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || ($c['ep_conferencia_humana'] ?? false) || isset($c['numero_pedido'])) {
                return false;
            }
            $c['ep_conferencia_humana'] = true;
            $c['ep_motivo'] = Str::limit($detalhe, 300);
            $p->update(['correlacao' => $c]);

            return true;
        });
    }

    public static function rotulo(CertidaoPedido $p): string
    {
        return match ($p->estado) {
            self::COTANDO => 'Preparando o título no ONR',
            self::COTADA => 'Valor pronto para confirmar',
            self::ENVIANDO => ($p->correlacao['ep_conferencia_humana'] ?? false) ? 'Em conferência pela equipe' : 'Enviando ao cartório',
            self::PROTOCOLADO => match (self::situacao($p->correlacao['status_onr'] ?? null)) {
                'exigencia' => 'Exigência do cartório',
                'pagamento' => 'Aguardando o pagamento do registro',
                'registrado' => 'Registrado',
                'cancelado' => 'Cancelado no cartório',
                'devolvido' => 'Devolvido pelo cartório',
                default => 'Prenotado no cartório',
            },
            self::CANCELADA => 'Cancelado',
            default => 'Não enviado',
        };
    }

    private static function data(string $v): ?string
    {
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim($v), $m) !== 1 || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return \Carbon\Carbon::createFromFormat('d/m/Y', $m[0])->startOfDay()->lte(now()) ? $m[0] : null;
    }

    private static function curto(mixed $v, int $max): ?string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', (string) $v));

        return mb_strlen($t) <= $max && preg_match('/[<>;|]/', $t) !== 1 ? $t : null;
    }

    /** @return list<array{documento: string, nome: string}>|null */
    private static function partes(array $lista): ?array
    {
        if (count($lista) > 20) {
            return null;
        }
        $saida = [];
        foreach ($lista as $p) {
            $doc = Documento::normalizar((string) ($p['documento'] ?? ''));
            $nome = self::curto(mb_strtoupper((string) ($p['nome'] ?? '')), 150);
            if (! in_array(strlen((string) $doc), [11, 14], true) || ! Documento::valido((string) $doc) || $nome === null || mb_strlen($nome) < 3) {
                return null;
            }
            $saida[] = ['documento' => (string) $doc, 'nome' => $nome];
        }

        return $saida;
    }

    private function atualizarCard(CertidaoPedido $p, string $status, string $mensagem): void
    {
        $r = $p->consulta_lote_id ? ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->first() : null;
        if ($r !== null) {
            $dados = (array) $r->resultado_dados;
            $dados[self::TIPO] = ['status_consulta' => $status, 'mensagem' => $mensagem];
            $r->update(['resultado_dados' => $dados]);
        }
    }

    private function travar(CertidaoPedido $pedido): CertidaoPedido
    {
        return CertidaoPedido::whereKey($pedido->id)->where('tipo', self::TIPO)->lockForUpdate()->firstOrFail();
    }

    private function exigir(bool $ok, string $mensagem): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['pedido' => $mensagem]);
        }
    }
}
