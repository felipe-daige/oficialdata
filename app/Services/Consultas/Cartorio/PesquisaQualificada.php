<?php

namespace App\Services\Consultas\Cartorio;

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\ProvedorCusto;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\SaldoService;
use App\Support\AccountContext;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Documento;
use App\Support\PapelParticipante;
use App\Support\Uf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pesquisa qualificada do RI Digital (F2): o cliente escolhe CPF/CNPJ, cidade e cartórios, vê o preço
 * cotado ao vivo no ONR (R$ 0) e confirma. Contrato e fases: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
 *
 *   qualif_cotando ──(robô cota)──▶ qualif_cotada ──(confirmar: débito único)──▶ qualif_enviando ──▶ qualif_aguarda
 *        │                              │                                          │   (protocolo; cartórios em até 5 dias úteis)
 *        └─ falhou (R$ 0)               └─ qualif_cancelada (R$ 0)                 └─ falhou (recusa ANTES do ato: valor devolvido)
 *
 * 🔴 Depois do envio sem prova, nada se repete nem se devolve sozinho: a reconciliação lê a intenção
 * durável do robô (`PesquisaQualificadaRobo::reconciliar`). Todos os estados ficam fora do sweep
 * `certidoes:verificar-pedidos` (não estão em `CertidaoPedido::ABERTOS`).
 *
 * Taxa nossa = a da pesquisa prévia, POR PEDIDO (Felipe, 01/12/2026), sobre o total que o ONR cota.
 */
class PesquisaQualificada
{
    public const TIPO = 'registradores_pesquisa_qualificada';

    /** Decisão de 01/12/2026: a mesma taxa da pesquisa prévia, uma vez por pedido. */
    public const TAXA_DE = 'pesquisa_previa_bens';

    public const COTANDO = 'qualif_cotando';

    public const COTADA = 'qualif_cotada';

    public const ENVIANDO = 'qualif_enviando';

    public const AGUARDA = 'qualif_aguarda';

    public const CANCELADA = 'qualif_cancelada';

    public const PROTOCOLO = '/^\d{4,15}$/D';

    /** Prazo que o portal declara para o cartório com ocorrência responder. */
    public const PRAZO_DIAS_UTEIS = 5;

    /** Intervalo entre leituras da listagem do ONR depois do envio (07/12/2026). */
    public const ACOMPANHAR_A_CADA_HORAS = 3;

    private const MAX_CARTORIOS = 30;

    /** Cotação sem resposta além disto é dada como falha (o job morreu). */
    public const COTACAO_SEM_RESPOSTA_MIN = 10;

    /** Mesma pesquisa ainda aguardando os cartórios: não se paga duas vezes. */
    private const REPETIDA_DIAS = 10;

    /** Finalidade LGPD do cadastro da pessoa pesquisada a pedido do parceiro. */
    private const FINALIDADE_PARCEIRO = 'Pesquisa qualificada de imóveis pedida pelo parceiro';

    public static function habilitadaPara(?User $ator): bool
    {
        if (! config('consultas.registradores.qualificada.habilitado', false) || $ator === null) {
            return false;
        }

        return ! config('consultas.registradores.qualificada.somente_admin', true) || (bool) $ator->is_admin;
    }

    /**
     * Ordinal → rótulo, como o ONR escreve ("01º RI - SÃO PAULO - SP"). Rótulo sem ordinal fica de fora:
     * o robô escolhe o cartório pelo ordinal da cidade e não haveria como pedi-lo.
     *
     * @param  list<string>  $rotulos
     * @return array<int, string>
     */
    public static function ordinaisDe(array $rotulos): array
    {
        $saida = [];
        foreach ($rotulos as $rotulo) {
            if (preg_match('/^(\d{1,2})º/u', trim((string) $rotulo), $m) === 1 && (int) $m[1] > 0) {
                $saida[(int) $m[1]] ??= (string) $rotulo;
            }
        }
        ksort($saida);

        return $saida;
    }

    /** @return array<int, string> */
    public static function cartoriosDaCidade(string $uf, string $municipio): array
    {
        $nome = self::municipioDoRol($uf, $municipio);

        return $nome === null ? [] : self::ordinaisDe(CoberturaOnr::cartoriosDaUf(Uf::normalizar($uf))[$nome] ?? []);
    }

    /** O nome do município como o rol do ONR o grava, ou `null` fora do rol. */
    public static function municipioDoRol(string $uf, string $municipio): ?string
    {
        $alvo = self::canonico($municipio);
        foreach (array_keys(CoberturaOnr::cartoriosDaUf(Uf::normalizar($uf))) as $nome) {
            if ($alvo !== '' && self::canonico((string) $nome) === $alvo) {
                return (string) $nome;
            }
        }

        return null;
    }

    /**
     * `canal = api` (API pública, 08/12/2026): preço do canal API e lote de origem `api`. O canal entra no escopo: a
     * cotação da tela não é devolvida ao orçamento da API (o GET da API só enxerga os pedidos dela), e vice-versa.
     *
     * @param  array{documento?: mixed, uf?: mixed, municipio?: mixed, cartorios?: mixed}  $dados
     */
    public function pedirCotacao(User $ator, array $dados, ?string $canal = null): CertidaoPedido
    {
        $this->exigir(self::habilitadaPara($ator), 'A pesquisa qualificada ainda não está disponível.');
        $canal = $canal === MargemOnrResolver::CANAL_API ? $canal : null;
        $dono = $ator->accountOwner();
        [$documento, $uf, $municipio, $pedidos] = $this->validados($dono, $dados);

        $escopo = hash('sha256', json_encode(array_merge([$dono->id, $documento, $uf, Str::slug($municipio), $pedidos], $canal ? [$canal] : [])));
        // Participante nunca nasce órfão: o dono padrão é a empresa própria (docs/plataforma/identidade).
        $empresa = app(GarantirEmpresaPropria::class)->execute($dono);
        $this->exigir($empresa !== null, 'Cadastre o CPF ou CNPJ da sua empresa antes de pedir a pesquisa.');

        return DB::transaction(function () use ($ator, $dono, $documento, $uf, $municipio, $pedidos, $escopo, $empresa, $canal) {
            User::whereKey($dono->id)->lockForUpdate()->firstOrFail();
            $mesmos = CertidaoPedido::where('user_id', $dono->id)->where('tipo', self::TIPO)
                ->where('correlacao->qualif_escopo', $escopo)->lockForUpdate()->get();
            foreach ($mesmos as $p) {
                if ($p->estado === self::ENVIANDO) {
                    return $p;
                }
                if ($p->estado === self::COTANDO) {
                    if ($p->created_at->gt(now()->subMinutes(self::COTACAO_SEM_RESPOSTA_MIN))) {
                        return $p;
                    }
                    $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => 'A cotação não respondeu. Nada foi cobrado.', 'concluido_em' => now()]);
                }
                if ($p->estado === self::COTADA) {
                    if (! $this->vencida($p)) {
                        return $p;
                    }
                    $p->update(['estado' => self::CANCELADA, 'concluido_em' => now()]);
                }
                $protocoladoEm = $p->correlacao['protocolado_em'] ?? null;
                if ($p->estado === self::AGUARDA && $protocoladoEm && Carbon::parse($protocoladoEm)->gt(now()->subDays(self::REPETIDA_DIAS))) {
                    $this->exigir(false, 'Você já pediu esta pesquisa em '.Carbon::parse($protocoladoEm)->timezone('America/Sao_Paulo')->format('d/m/Y')
                        .'. Os cartórios respondem em até '.self::PRAZO_DIAS_UTEIS.' dias úteis.');
                }
            }

            $participante = Participante::firstOrCreate(['user_id' => $dono->id, 'documento' => $documento], [
                'origem_tipo' => 'MANUAL', 'tipo_documento' => strlen($documento) === 11 ? 'PF' : 'PJ',
                'cliente_id' => $empresa->id, 'papel' => PapelParticipante::INVESTIGADO,
            ]);
            $novo = CertidaoPedido::create([
                'user_id' => $dono->id, 'participante_id' => $participante->id, 'cliente_id' => $participante->cliente_id,
                'alvo_tipo' => 'participante', 'alvo_documento' => $documento, 'tipo' => self::TIPO,
                'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'estado' => self::COTANDO, 'tentativas' => 0,
                'alvo_contexto' => ['uf' => $uf, 'municipio' => $municipio, 'cartorios' => $pedidos, 'finalidade' => '2'],
                'correlacao' => array_filter(['qualif_escopo' => $escopo, 'chave_idempotencia' => (string) Str::uuid(),
                    'solicitado_por' => $ator->id, 'canal' => $canal], fn ($v) => $v !== null),
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarPesquisaQualificadaJob::dispatch($novo->id, 'cotar'));

            return $novo;
        });
    }

    /**
     * Cotação pedida por parceiro isento (Ficha do Imóvel, docs/plataforma/api/relatorios.md "Documentos"). Mesmas
     * validações da tela, com três diferenças: a pessoa pesquisada entra pelo `AlvoRelatorio` (a conta parceira não
     * tem empresa própria); sem a deduplicação por escopo nem a recusa de "já pediu", porque os pedidos são de
     * clientes diferentes do parceiro e a idempotência é a referência dele; e a marca `correlacao.parceiro`, que muda
     * o preço (o do Gratuito) e a confirmação (sem débito).
     *
     * @param  array{documento?: mixed, nome?: mixed, uf?: mixed, municipio?: mixed, cartorios?: mixed}  $dados
     */
    public function pedirCotacaoParceiro(Account $conta, array $dados, ?string $referencia = null): CertidaoPedido
    {
        $dono = $conta->owner;
        $this->exigir($dono !== null && self::habilitadaPara($dono), 'A pesquisa qualificada ainda não está disponível.');
        [$documento, $uf, $municipio, $pedidos] = $this->validados($dono, $dados);
        $nome = trim((string) ($dados['nome'] ?? ''));
        $ref = app(\App\Services\Relatorios\AlvoRelatorio::class)->resolver($dono, $documento, strlen($documento) === 11 ? 'PF' : 'PJ',
            $nome !== '' ? $nome : null, self::FINALIDADE_PARCEIRO);

        return DB::transaction(function () use ($conta, $dono, $documento, $uf, $municipio, $pedidos, $ref, $referencia) {
            $novo = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $ref['tipo'] === 'cliente' ? $ref['id'] : null,
                'participante_id' => $ref['tipo'] === 'participante' ? $ref['id'] : null, 'alvo_tipo' => $ref['tipo'], 'alvo_documento' => $documento,
                'tipo' => self::TIPO, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'estado' => self::COTANDO, 'tentativas' => 0,
                'alvo_contexto' => ['uf' => $uf, 'municipio' => $municipio, 'cartorios' => $pedidos, 'finalidade' => '2'],
                'correlacao' => ['chave_idempotencia' => (string) Str::uuid(), 'solicitado_por' => $dono->id,
                    'parceiro' => ['conta' => (int) $conta->id, 'referencia' => $referencia, 'isento' => true]],
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarPesquisaQualificadaJob::dispatch($novo->id, 'cotar')->onQueue(config('api.relatorios.fila')));

            return $novo;
        });
    }

    /**
     * Confirmação do parceiro isento: abre o envio sem débito, num lote a R$ 0 de origem `parceiro` com o resumo do
     * documento (o formato da `DocumentosApi`). O cliente do parceiro já pagou a ele; por isso cartórios que subiram
     * acima de `$emolumentoMax` recusam antes de qualquer ato.
     */
    public function confirmarParceiro(CertidaoPedido $pedido, Account $conta, string $versao, string $referencia, float $emolumentoMax): CertidaoPedido
    {
        return DB::transaction(function () use ($pedido, $conta, $versao, $referencia, $emolumentoMax) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['qualificada:limite']);
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', (int) $conta->owner_user_id)->where('tipo', self::TIPO)
                ->where('correlacao->parceiro->conta', (int) $conta->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (isset($c['confirmado_em'])) {
                return $p;
            }
            $this->exigir(self::habilitadaPara($conta->owner), 'A pesquisa qualificada ainda não está disponível.');
            $this->exigir($p->estado === self::COTADA, 'Não há preço para confirmar.');
            $this->exigir(hash_equals((string) ($c['versao'] ?? ''), $versao), 'O preço mudou. Confira o valor atualizado antes de confirmar.');
            $this->exigir(! $this->vencida($p), 'O preço venceu. Peça de novo para ver o valor atualizado.');
            $limite = (int) config('consultas.registradores.qualificada.limite_pedidos', 10);
            // Só os TRAVADOS contam (07/12/2026): fila normal do robô não é pane.
            $emVoo = \App\Support\Consultas\FreioEnvioOnr::travados([self::TIPO], self::ENVIANDO, 'qualif_conferencia_humana',
                (int) config('consultas.registradores.qualificada.travado_minutos', 30));
            $this->exigir($limite < 0 || $emVoo < $limite, 'A pesquisa qualificada está temporariamente indisponível. Nada foi cobrado.');
            $ctx = (array) $p->alvo_contexto;
            $emolumento = round((float) $ctx['preco']['emolumento'], 2);
            $this->exigir($emolumento <= round($emolumentoMax, 2), 'O valor dos cartórios subiu: era '.round($emolumentoMax, 2).', agora é '.$emolumento.'.');

            $lote = ConsultaLote::create([
                'user_id' => $p->user_id, 'cliente_id' => $p->cliente_id, 'plano_id' => null,
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => 0, 'tab_id' => 'doc-'.$referencia, 'fontes_selecionadas' => [self::TIPO], 'origem' => ConsultaLote::ORIGEM_PARCEIRO,
                'resultado_resumo' => ['documento_parceiro' => ['referencia' => $referencia, 'doc' => 'qualificada', 'chave' => self::TIPO, 'preco' => [
                    'taxa' => round((float) $ctx['preco']['taxa_servico'], 2), 'execucao' => 0.0, 'emolumento' => $emolumento,
                    'total' => round((float) $ctx['preco']['total'], 2),
                ]]],
            ]);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'participante_id' => $p->participante_id, 'cliente_id' => $p->cliente_id,
                'alvo_tipo' => $p->alvo_tipo, 'alvo_documento' => $p->alvo_documento,
                'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [self::TIPO => $this->bloco('ENVIANDO', 'Enviando o pedido ao ONR.')],
            ]);
            $c['confirmado_em'] = now()->toIso8601String();
            $c['confirmado_por'] = (int) $conta->owner_user_id;
            $c['qualif_fase'] = 'preparacao';
            $c['parceiro']['referencia'] = $referencia;
            $p->update(['estado' => self::ENVIANDO, 'consulta_lote_id' => $lote->id, 'correlacao' => $c]);
            if (app(\App\Services\Api\TetoCartorioParceiro::class)->cartorio($conta, $p, $emolumento, \App\Jobs\AndarPesquisaQualificadaJob::class)) {
                return $p;
            }
            DB::afterCommit(fn () => \App\Jobs\AndarPesquisaQualificadaJob::dispatch($p->id, 'enviar')->onQueue(config('api.relatorios.fila')));

            return $p;
        });
    }

    /** A cotação mostrada ao cliente do parceiro tem os mesmos dados do pedido que chegou agora? */
    public function mesmosDados(CertidaoPedido $p, User $dono, array $dados): bool
    {
        try {
            [$documento, $uf, $municipio, $pedidos] = $this->validados($dono, $dados);
        } catch (ValidationException) {
            return false;
        }
        $ctx = (array) $p->alvo_contexto;

        return $p->tipo === self::TIPO && $p->alvo_documento === $documento && ($ctx['uf'] ?? null) === $uf
            && ($ctx['municipio'] ?? null) === $municipio && array_map('intval', (array) ($ctx['cartorios'] ?? [])) === $pedidos;
    }

    /**
     * Validação comum da tela e do parceiro.
     *
     * @return array{0: string, 1: string, 2: string, 3: list<int>}
     */
    private function validados(User $dono, array $dados): array
    {
        $this->exigir(! ExigeDeposito::bloqueada(self::TIPO, $dono->id), ExigeDeposito::MOTIVO);
        $documento = Documento::normalizar((string) ($dados['documento'] ?? ''));
        $this->exigir($documento !== '' && Documento::valido($documento), 'Informe um CPF ou CNPJ válido.');
        $uf = Uf::normalizar((string) ($dados['uf'] ?? ''));
        $this->exigir(Uf::valida($uf), 'Escolha a UF.');
        $municipio = self::municipioDoRol($uf, (string) ($dados['municipio'] ?? ''));
        $this->exigir($municipio !== null, 'Escolha uma cidade da lista.');
        $rol = self::cartoriosDaCidade($uf, $municipio);
        $pedidos = array_map(fn ($n) => (int) $n, array_values((array) ($dados['cartorios'] ?? [])));
        $this->exigir($pedidos !== [] && count($pedidos) <= self::MAX_CARTORIOS
            && count(array_unique($pedidos)) === count($pedidos)
            && array_diff($pedidos, array_keys($rol)) === [], 'Escolha os cartórios da lista desta cidade.');
        sort($pedidos);

        return [$documento, $uf, $municipio, $pedidos];
    }

    /** O robô cotou: preço congelado com versão, é ele que o cliente confirma. */
    public function registrarCotacao(CertidaoPedido $pedido, array $preparo): void
    {
        DB::transaction(function () use ($pedido, $preparo) {
            $p = $this->travar($pedido);
            if ($p->estado !== self::COTANDO) {
                return;
            }
            $ctx = (array) $p->alvo_contexto;
            $total = round((float) ($preparo['total'] ?? 0), 2);
            $porOrdinal = collect((array) ($preparo['cartorios'] ?? []))->keyBy(fn ($c) => (int) ($c['numero'] ?? 0));
            if (($preparo['estado'] ?? '') !== 'SUCESSO' || $total <= 0
                || $porOrdinal->keys()->sort()->values()->all() !== $ctx['cartorios']) {
                throw new \RuntimeException('Cotação da pesquisa qualificada incompleta ou fora do pedido.');
            }
            $ctx['cotacao'] = ['total' => $total, 'cartorios' => $porOrdinal->map(fn ($c) => [
                'numero' => (int) $c['numero'], 'nome' => (string) ($c['nome'] ?? ''), 'total' => round((float) ($c['total'] ?? 0), 2),
            ])->values()->all()];
            // Parceiro isento: o preço do Gratuito (user 0), nunca o plano da conta parceira. API pública: o preço do canal.
            $ctx['preco'] = PrecoOnr::detalhar(self::TAXA_DE, $total, 0.0, ['user_id' => isset($p->correlacao['parceiro']) ? 0 : $p->user_id]
                + (self::doCanalApi($p) ? ['canal' => MargemOnrResolver::CANAL_API] : []));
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

    public function confirmar(CertidaoPedido $pedido, User $ator, string $versao): CertidaoPedido
    {
        $dono = $ator->accountOwner();

        return DB::transaction(function () use ($pedido, $ator, $dono, $versao) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['qualificada:limite']);
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', $dono->id)->where('tipo', self::TIPO)
                ->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (isset($c['confirmado_em'])) {
                return $p; // reenvio (duplo clique, outra aba): não debita outra vez
            }
            $this->exigir(self::habilitadaPara($ator), 'A pesquisa qualificada ainda não está disponível.');
            $this->exigir($p->estado === self::COTADA, 'Não há preço para confirmar.');
            $this->exigir(hash_equals((string) ($c['versao'] ?? ''), $versao), 'O preço mudou. Confira o valor atualizado antes de confirmar.');
            $this->exigir(! $this->vencida($p), 'O preço venceu. Peça de novo para ver o valor atualizado.');
            // Freio, não fila: conta só o envio pago ainda SEM protocolo. O protocolado espera os cartórios por até
            // 5 dias úteis e não segura vaga (mesma regra das certidões por tipo, 03/12/2026).
            $limite = (int) config('consultas.registradores.qualificada.limite_pedidos', 10);
            // Só os TRAVADOS contam (07/12/2026): fila normal do robô não é pane.
            $emVoo = \App\Support\Consultas\FreioEnvioOnr::travados([self::TIPO], self::ENVIANDO, 'qualif_conferencia_humana',
                (int) config('consultas.registradores.qualificada.travado_minutos', 30));
            $this->exigir($limite < 0 || $emVoo < $limite, 'A pesquisa qualificada está temporariamente indisponível. Nada foi cobrado.');

            $ctx = (array) $p->alvo_contexto;
            $total = (float) $ctx['preco']['total'];
            $emolumento = (float) $ctx['preco']['emolumento'];
            $saldo = app(SaldoService::class);
            $this->exigir($saldo->hasEnough($dono, $total), $saldo->motivoIndisponibilidade($dono, $total) ?? 'Saldo insuficiente.');
            // Emolumento é dinheiro de terceiro: crédito de campanha não paga.
            $this->exigir($saldo->saldoProprioSuficiente($dono, $total, $emolumento), $saldo->motivoSaldoProprio());

            $lote = ConsultaLote::create([
                'user_id' => $dono->id, 'cliente_id' => $p->cliente_id, 'plano_id' => null,
                // Já concluído: o `consultas:expirar-travados` fecharia (e estornaria) lote em processamento.
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => $total, 'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => [self::TIPO],
                'origem' => self::doCanalApi($p) ? 'api' : 'web',
            ]);
            $this->exigir((bool) $saldo->debitar($dono, $total, 'consulta_lote', 'Pesquisa qualificada #'.$p->id, $lote,
                parcelaSemCortesia: $emolumento), 'Não foi possível debitar o saldo.');
            // Volume do mês (07/12/2026): o ato pago ocupa uma posição no contador do cartório.
            $c['volume_registro_id'] = app(\App\Services\Consultas\VolumeMensal::class)
                ->registrar($dono, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, self::TIPO, 'pedido:'.$p->id, (int) $lote->id);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'participante_id' => $p->participante_id, 'cliente_id' => $p->cliente_id,
                'alvo_tipo' => 'participante', 'alvo_documento' => $p->alvo_documento,
                'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [self::TIPO => $this->bloco('ENVIANDO', 'Enviando o pedido ao ONR.')],
            ]);
            $c['confirmado_em'] = now()->toIso8601String();
            $c['confirmado_por'] = $this->ator($ator);
            $c['qualif_fase'] = 'preparacao';
            $p->update(['estado' => self::ENVIANDO, 'consulta_lote_id' => $lote->id, 'correlacao' => $c]);
            DB::afterCommit(fn () => \App\Jobs\AndarPesquisaQualificadaJob::dispatch($p->id, 'enviar'));

            return $p;
        });
    }

    public function cancelar(CertidaoPedido $pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $p = $this->travar($pedido);
            $this->exigir(in_array($p->estado, [self::COTANDO, self::COTADA], true),
                'Pedido já confirmado: fale com a equipe se precisar de ajuda.');
            $p->update(['estado' => self::CANCELADA, 'concluido_em' => now()]);
        });
    }

    /**
     * Devolve o valor uma vez e encerra. Antes da fase `envio` nada foi ao ONR; depois dela, só com
     * prova (`comProva`): o robô disse que não houve ato, ou nós não chegamos a chamá-lo.
     *
     * @return bool `false` = nada mudou (outra execução já decidiu, protocolo gravado ou conferência humana)
     */
    public function estornarSemAto(CertidaoPedido $pedido, string $motivo, bool $comProva = false): bool
    {
        return DB::transaction(function () use ($pedido, $motivo, $comProva) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || isset($c['numero_pedido']) || ($c['qualif_conferencia_humana'] ?? false)
                || ($c['qualif_estornado'] ?? false) || (! $comProva && ($c['qualif_fase'] ?? '') !== 'preparacao')) {
                return false;
            }
            $total = (float) (((array) $p->alvo_contexto)['preco']['total'] ?? 0);
            $ja = SaldoTransacao::where('source_type', CertidaoPedido::class)->where('source_id', $p->id)
                ->where('type', 'consulta_refund')->exists();
            // Parceiro isento não pagou aqui: quem devolve é ele, ao cliente dele.
            if ($total > 0 && ! $ja && $p->user && ! isset($c['parceiro'])) {
                app(SaldoService::class)->add($p->user, $total, 'consulta_refund', 'Pesquisa qualificada #'.$p->id.' não enviada ao ONR', $p);
            }
            // Volume do mês (07/12/2026): o ato devolvido libera a posição.
            app(\App\Services\Consultas\FranquiaCota::class)->estornarRegistro($c['volume_registro_id'] ?? null);
            $c['qualif_estornado'] = true;
            $c['qualif_motivo'] = Str::limit($motivo, 300);
            $c['reconciliar_em'] = null;
            $mensagem = 'Não foi possível enviar o pedido ao ONR e nada foi cobrado pelo cartório. O valor voltou ao seu saldo.';
            $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $mensagem, 'concluido_em' => now(), 'correlacao' => $c]);
            $this->atualizarCard($p, 'CANCELADO', $mensagem);

            return true;
        });
    }

    /** O protocolo prova o ato: grava uma vez, nunca troca, e registra o emolumento cotado. */
    public function registrarProtocolo(CertidaoPedido $pedido, string $protocolo, ?float $saldoDepois = null): void
    {
        if (preg_match(self::PROTOCOLO, $protocolo) !== 1) {
            throw new \LogicException('Protocolo da pesquisa qualificada fora do formato.');
        }
        DB::transaction(function () use ($pedido, $protocolo, $saldoDepois) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['qualificada:protocolo:'.$protocolo]);
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            $atual = $c['numero_pedido'] ?? null;
            if ($atual !== null && $atual !== $protocolo) {
                throw new \LogicException('Protocolo gravado não pode ser substituído.');
            }
            if (CertidaoPedido::whereKeyNot($p->id)->where('tipo', self::TIPO)->where('correlacao->numero_pedido', $protocolo)->exists()) {
                throw new \LogicException('Protocolo da pesquisa qualificada já pertence a outro pedido.');
            }
            if ($atual === null && $p->estado !== self::ENVIANDO) {
                throw new \LogicException('Pedido fora do envio não recebe protocolo.');
            }
            $c['numero_pedido'] = $protocolo;
            $c['qualif_fase'] = 'confirmado';
            $c['protocolado_em'] ??= now()->toIso8601String();
            if ($saldoDepois !== null) {
                $c['qualif_saldo_depois'] ??= $saldoDepois;
            }
            if (! ($c['qualif_custo_registrado'] ?? false)) {
                $ctx = (array) $p->alvo_contexto;
                ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'emolumento/'.self::TIPO.'/'.$c['chave_idempotencia'],
                    'fonte_chave' => self::TIPO, 'custo_reais' => (float) ($ctx['preco']['emolumento'] ?? 0),
                    'account_id' => Account::where('owner_user_id', $p->user_id)->value('id'),
                    'preco_cliente_reais' => $ctx['preco']['total'] ?? null, 'billable' => true, 'code' => 200,
                    // Protocolo prova o ato, não o valor debitado: a cotação fica como estimativa.
                    'status' => 'estimado', 'consulta_lote_id' => $p->consulta_lote_id, 'origem' => 'consulta', 'created_at' => now()]);
                $c['qualif_custo_registrado'] = true;
            }
            $c['reconciliar_em'] = null;
            $p->update(['estado' => self::AGUARDA, 'correlacao' => $c, 'erro' => null, 'proxima_verificacao_em' => now()->addHour()]);
            $this->atualizarCard($p, 'EM_EMISSAO', 'Pedido feito no ONR, protocolo '.$protocolo.'. Os cartórios respondem em até '
                .self::PRAZO_DIAS_UTEIS.' dias úteis.');
        });
    }

    /**
     * Protocolo que o portal mostrou e que não pôde ser gravado (já é de outro pedido, ou este já foi
     * estornado): fica registrado em qualquer estado e a equipe decide. Nunca se perde em silêncio.
     */
    public function registrarProtocoloObservado(CertidaoPedido $pedido, string $protocolo, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $protocolo, $motivo) {
            $p = $this->travar($pedido);
            $p->update(['correlacao' => array_replace((array) $p->correlacao, [
                'qualif_protocolo_observado' => $protocolo, 'qualif_conferencia_humana' => true,
                'qualif_motivo' => Str::limit($motivo, 300), 'reconciliar_em' => null,
            ])]);
            if ($p->estado === self::ENVIANDO) {
                $this->atualizarCard($p, 'ENVIANDO', 'O envio ao ONR está em conferência pela nossa equipe. Não peça de novo.');
            }
        });
    }

    /**
     * Envio sem prova esgotou a reconciliação: nada se repete nem se devolve sozinho.
     *
     * @return bool `false` = o pedido já tinha desfecho
     */
    public function marcarConferenciaHumana(CertidaoPedido $pedido, string $detalhe): bool
    {
        return DB::transaction(function () use ($pedido, $detalhe) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || isset($c['numero_pedido']) || ($c['qualif_conferencia_humana'] ?? false)) {
                return false;
            }
            $c['qualif_conferencia_humana'] = true;
            $c['qualif_motivo'] = Str::limit($detalhe, 300);
            $c['reconciliar_em'] = null;
            $p->update(['correlacao' => $c]);
            $this->atualizarCard($p, 'ENVIANDO', 'O envio ao ONR está em conferência pela nossa equipe. Não peça de novo.');

            return true;
        });
    }

    /** A equipe conferiu no RI Digital: protocolo achado, ou nada foi enviado (`null`, devolve o valor). */
    public function resolverConferencia(CertidaoPedido $pedido, ?string $protocolo): bool
    {
        return DB::transaction(function () use ($pedido, $protocolo) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || ! ($c['qualif_conferencia_humana'] ?? false)) {
                return false;
            }
            unset($c['qualif_conferencia_humana']);
            $c['qualif_conferido_em'] = now()->toIso8601String();
            $p->update(['correlacao' => $c]);
            if ($protocolo === null) {
                return $this->estornarSemAto($p, 'conferência da equipe: nada enviado ao ONR', comProva: true);
            }
            $this->registrarProtocolo($p, $protocolo);

            return true;
        });
    }

    /** Em que pé está o pedido, como o cliente lê. */
    /**
     * Uma linha da listagem do ONR para o protocolo (situações da ajuda da tela, 07/12/2026). Grava a situação, agenda a
     * próxima leitura e encerra o acompanhamento quando todos os cartórios responderam ou nenhum achou ocorrência. Ler a
     * resposta de cada cartório segue com a equipe ("Visualizar Resposta" ainda não visto com pedido real).
     *
     * @param  array{status?: mixed, resposta?: mixed}  $linha
     * @return bool `true` quando a situação mudou
     */
    public function atualizarStatus(CertidaoPedido $pedido, array $linha): bool
    {
        return DB::transaction(function () use ($pedido, $linha) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::AGUARDA || ($c['qualif_final'] ?? false)) {
                return false;
            }
            $status = Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) ($linha['status'] ?? ''))), 60, '');
            $mudou = $status !== '' && $status !== ($c['status_onr'] ?? null);
            if ($status !== '') {
                $c['status_onr'] = $status;
            }
            $c['status_em'] = now()->toIso8601String();
            $c['qualif_resposta'] = (bool) ($linha['resposta'] ?? false);
            $final = in_array(self::situacao($status), ['disponivel', 'sem_ocorrencias'], true);
            if ($final) {
                $c['qualif_final'] = true;
            }
            $p->update(['correlacao' => $c, 'proxima_verificacao_em' => $final ? null : now()->addHours(self::ACOMPANHAR_A_CADA_HORAS),
                'concluido_em' => $final ? now() : $p->concluido_em]);
            if ($mudou) {
                $this->atualizarCard($p, $final ? 'CONCLUIDO' : 'EM_EMISSAO', match (self::situacao($status)) {
                    'disponivel' => 'Todos os cartórios responderam. A equipe confere as respostas e envia o resultado.',
                    'sem_ocorrencias' => 'Nenhum cartório encontrou ocorrência para este CPF ou CNPJ.',
                    'com_respostas' => 'Parte dos cartórios já respondeu; os outros têm até '.self::PRAZO_DIAS_UTEIS.' dias úteis.',
                    default => 'Os cartórios estão buscando. Respondem em até '.self::PRAZO_DIAS_UTEIS.' dias úteis.',
                });
            }

            return $mudou;
        });
    }

    /** A situação do ONR em poucas famílias: `processando`, `com_respostas`, `disponivel`, `sem_ocorrencias`, `nao_enviado` ou `andamento`. */
    public static function situacao(?string $status): string
    {
        $s = mb_strtolower((string) $status);

        return match (true) {
            str_contains($s, 'sem ocorr') => 'sem_ocorrencias',
            str_contains($s, 'com resposta') => 'com_respostas',
            str_contains($s, 'dispon') => 'disponivel',
            str_contains($s, 'process') => 'processando',
            str_contains($s, 'não enviado') || str_contains($s, 'nao enviado') => 'nao_enviado',
            default => 'andamento',
        };
    }

    public static function rotulo(CertidaoPedido $p): string
    {
        $c = (array) $p->correlacao;

        return match (true) {
            $p->estado === self::COTANDO => 'Cotando no ONR',
            $p->estado === self::COTADA => 'Aguardando sua confirmação',
            $p->estado === self::ENVIANDO && ($c['qualif_conferencia_humana'] ?? false) => 'Envio em conferência pela equipe',
            $p->estado === self::ENVIANDO => 'Enviando ao ONR',
            $p->estado === self::AGUARDA => match (self::situacao($c['status_onr'] ?? null)) {
                'processando' => 'Os cartórios estão buscando',
                'com_respostas' => 'Parte dos cartórios respondeu',
                'disponivel' => 'Todos os cartórios responderam',
                'sem_ocorrencias' => 'Nenhum cartório encontrou ocorrência',
                default => 'Aguardando os cartórios',
            },
            $p->estado === self::CANCELADA => 'Cancelado sem cobrança',
            ($c['qualif_estornado'] ?? false) => 'Não enviado, valor devolvido',
            default => 'Não foi possível cotar, nada cobrado',
        };
    }

    /** Pedido aberto pela API pública (`correlacao.canal = api`). */
    public static function doCanalApi(CertidaoPedido $p): bool
    {
        return ($p->correlacao['canal'] ?? null) === MargemOnrResolver::CANAL_API;
    }

    /** Minutos em que a cotação vale para ser confirmada. */
    public static function validadeMinutos(): int
    {
        return (int) config('consultas.registradores.qualificada.validade_cotacao_minutos', 60);
    }

    public function vencida(CertidaoPedido $p): bool
    {
        $em = ((array) $p->alvo_contexto)['cotada_em'] ?? null;

        return $em === null || Carbon::parse($em)->addMinutes(self::validadeMinutos())->isPast();
    }

    private function atualizarCard(CertidaoPedido $p, string $status, string $mensagem): void
    {
        if ($p->consulta_lote_id === null) {
            return;
        }
        $r = ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->first();
        if ($r === null) {
            return;
        }
        $dados = (array) $r->resultado_dados;
        $dados[self::TIPO] = $this->bloco($status, $mensagem) + array_filter([
            'identificadores' => isset($p->correlacao['numero_pedido']) ? ['numero_pedido' => $p->correlacao['numero_pedido']] : null,
        ]);
        $r->update(['resultado_dados' => $dados]);
    }

    private function bloco(string $status, string $mensagem): array
    {
        return ['status' => $status === 'CANCELADO' ? 'Cancelado' : 'Em andamento', 'status_consulta' => $status, 'mensagem' => $mensagem];
    }

    private function travar(CertidaoPedido $pedido): CertidaoPedido
    {
        return CertidaoPedido::whereKey($pedido->id)->where('tipo', self::TIPO)->lockForUpdate()->firstOrFail();
    }

    private static function canonico(string $s): string
    {
        return Str::upper(Str::ascii(trim(preg_replace('/\s+/u', ' ', $s))));
    }

    private function ator(User $ator): int
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor()->id : $ator->id;
    }

    private function exigir(bool $condicao, string $mensagem): void
    {
        if (! $condicao) {
            throw ValidationException::withMessages(['pedido' => $mensagem]);
        }
    }
}
