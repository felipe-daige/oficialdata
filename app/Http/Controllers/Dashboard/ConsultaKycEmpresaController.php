<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoKycEmpresa;
use App\Services\Api\ResolvedorAlvoApi;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Support\Cnpj;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Documento;
use App\Support\Kyc\ChecagemDoLote;
use App\Support\Kyc\ComposicaoKycEmpresa;
use App\Support\Kyc\MatrizKycEmpresa;
use App\Support\Kyc\PrecoKyc;
use App\Support\Monitoramento\PlanoCatalog;
use App\Support\TelaOrigemConsulta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * KYC de empresa na tela, a Checagem de Empresa do Estúdio: a lista de CNPJ, um KYC por CNPJ.
 *
 * Não debita por conta própria: entrega os alvos ao {@see ExecutarLoteAvulsoService} com a opção `kyc`,
 * a mesma da API, então preço (`PrecoKyc`, faixa por volume), rateio, estorno e prazo por CNPJ são um só.
 */
class ConsultaKycEmpresaController extends Controller
{
    public const CODIGO = 'kyc_empresa';

    public const MAX_CNPJS = 1000;

    /** parte => rótulo, na ordem da tela. */
    public const PARTES = [
        'processos' => 'Processos',
        'cobrancas' => 'Cobranças e negativações',
        'trabalhista' => 'Débito trabalhista',
        'dividas' => 'Dívida ativa',
    ];

    public function __construct(
        private readonly PrecoKyc $preco,
        private readonly ResolvedorAlvoApi $resolvedor,
        private readonly ExecutarLoteAvulsoService $executor,
    ) {}

    /**
     * A tela abre para quem a API abre ({@see CatalogoApisProprias::abertaPara()} sobre a spec do KYC):
     * só admin até o smoke pago. O `is_active` do kit no {@see PlanoCatalog} fica falso para sempre;
     * ligado, ele viraria plano da escada, a R$ 2,90 fixos e sem `PrecoKyc` nem prazo.
     */
    public static function liberada(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        $catalogo = app(CatalogoApisProprias::class);

        return $catalogo->abertaPara($catalogo->porSlug(EspecificacaoKycEmpresa::SLUG), $user->accountOwner()->ownedAccount);
    }

    /** A tela antiga virou a gaveta da Checagem de Empresa, em Relatórios do Estúdio. */
    public function index()
    {
        abort_unless(self::liberada(Auth::user()), 404);

        return redirect()->to(route('app.relatorios.historico', ['estudio' => 1]).'#checagem');
    }

    /**
     * O lote da Checagem no Estúdio: contagem por estado, a lista de empresas e o detalhe da escolhida.
     * Só lê o lote ({@see ChecagemDoLote}); o laudo é o Resultado do lote, o mesmo das consultas.
     */
    public function resultado(Request $request, int $lote)
    {
        abort_unless(self::liberada(Auth::user()), 404);
        app(EstudioController::class)->conta();
        $lote = ChecagemDoLote::daTela((int) Auth::id())->findOrFail($lote);
        $empresas = ChecagemDoLote::empresas($lote, detalhe: true);
        $contagem = array_fill_keys(array_keys(ChecagemDoLote::ESTADOS), 0);
        foreach ($empresas as $empresa) {
            $contagem[$empresa['estado']]++;
        }
        $aberto = ChecagemDoLote::aberto($lote);
        $quantidade = max((int) $lote->total_participantes, count($empresas));
        // A empresa que o lote ainda não começou também está em curso.
        $contagem['checando'] += $aberto ? $quantidade - count($empresas) : 0;
        $cobrado = round((float) $lote->creditos_cobrados, 2);
        $escolhida = collect($empresas)->firstWhere('chave', (string) $request->query('empresa')) ?? $empresas[0] ?? null;

        return response()->view('autenticado.investigacao.checagem', [
            'lote' => $lote,
            'quantidade' => $quantidade,
            'empresas' => $empresas,
            'escolhida' => $escolhida,
            'contagem' => $contagem,
            'aberto' => $aberto,
            'cobrado' => $cobrado,
            'devolvido' => round($lote->totalEstornado(), 2),
            // O lote guarda o débito inteiro: o preço de cada CNPJ (faixa de volume, fonte fora do ar) não fica gravado.
            'porEmpresa' => $quantidade === 1 ? $cobrado : null,
            'laudo' => ! $aberto && $lote->status !== ConsultaLote::STATUS_ERRO && $lote->resultados()->exists(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** O mesmo preço do débito. Não grava nem cobra. */
    public function cotar(Request $request): JsonResponse
    {
        abort_unless(self::liberada(Auth::user()), 404);
        ['cnpjs' => $cnpjs, 'partes' => $partes] = $this->pedido($request);
        $conta = $this->conta();

        // A matriz do KYC é a mesma em todo CNPJ (sem a regra da raiz, {@see MatrizKycEmpresa}): um alvo
        // de mentira diz o que está no ar para a lista inteira.
        $alvo = ['tipo' => 'participante', 'id' => 0, 'documento' => $cnpjs[0], 'tipo_pessoa' => 'PJ',
            'user_id' => (int) Auth::id()];
        $noAr = MatrizKycEmpresa::montar($partes, [$alvo])->fontesDe($alvo);
        if (array_diff($noAr, ['cadastro']) === []) {
            throw ValidationException::withMessages(['partes' => 'Nenhuma parte escolhida está disponível agora. Nada foi cobrado.']);
        }

        // Mesma conta do executor: fonte fora do ar não é cobrada.
        $porCnpj = array_column($this->preco->precificar($conta, $partes, array_fill(0, count($cnpjs), $noAr)), 'total');

        // Parte só está fora quando nenhuma fonte dela está no ar; com tribunal a menos, ela roda e é cobrada.
        $foraPorBloco = array_count_values(array_map(
            ComposicaoKycEmpresa::blocoDe(...),
            array_diff(ComposicaoKycEmpresa::fontes($partes), $noAr),
        ));
        $totalPorBloco = array_count_values(array_map(ComposicaoKycEmpresa::blocoDe(...), ComposicaoKycEmpresa::fontes($partes)));
        $inteiras = $parciais = [];
        foreach ($foraPorBloco as $bloco => $fora) {
            $rotulo = self::PARTES[$bloco] ?? 'Cadastro';
            if ($fora === $totalPorBloco[$bloco]) {
                $inteiras[] = $rotulo;
            } else {
                // Só os processos têm mais de uma fonte: uma por tribunal.
                $parciais[] = "{$rotulo}: {$fora} de {$totalPorBloco[$bloco]} tribunais fora do ar";
            }
        }

        return response()->json([
            'success' => true,
            'quantidade' => count($cnpjs),
            'total' => round(array_sum($porCnpj), 2),
            'por_cnpj' => $porCnpj[0],
            'menor_por_cnpj' => min($porCnpj),
            'indisponiveis' => $inteiras,
            'parciais' => $parciais,
        ]);
    }

    public function executar(Request $request): JsonResponse
    {
        abort_unless(self::liberada(Auth::user()), 404);
        ['cnpjs' => $cnpjs, 'partes' => $partes] = $this->pedido($request);
        $extra = $request->validate(['tab_id' => 'required|uuid', 'total_confirmado' => 'required|numeric|min:0']);
        $user = Auth::user();
        $conta = $this->conta();

        try {
            // A transação desfaz também os alvos criados quando o lote não nasce, e a trava da conta
            // faz o segundo envio do mesmo pedido achar o lote do primeiro. Conta antes do usuário,
            // na mesma ordem da API e do executor (o débito trava o dono depois): sem deadlock.
            $loteId = DB::transaction(function () use ($request, $user, $conta, $cnpjs, $partes, $extra) {
                Account::whereKey($conta->id)->lockForUpdate()->firstOrFail();
                $existente = ConsultaLote::where('user_id', $user->id)->where('tab_id', $extra['tab_id'])->value('id');
                if ($existente !== null) {
                    return (int) $existente;
                }

                $clienteId = $this->resolvedor->clienteDoAlvo($user, null);
                $alvos = array_map(function (string $cnpj) use ($user, $clienteId) {
                    $ref = $this->resolvedor->resolverAlvo($user, $cnpj, 'PJ', null, $clienteId, 'tela_kyc');

                    return $ref + ['documento' => $cnpj, 'tipo_pessoa' => 'PJ', 'razao_social' => $ref['nome'],
                        'user_id' => (int) $user->id];
                }, $cnpjs);

                $matriz = MatrizKycEmpresa::montar($partes, $alvos);
                if (array_diff($matriz->fontesAplicaveis(), ['cadastro']) === []) {
                    throw ValidationException::withMessages(['partes' => 'Nenhuma parte escolhida está disponível agora. Nada foi cobrado.']);
                }

                return (int) $this->executor->executar($user, $matriz, [
                    'tab_id' => $extra['tab_id'],
                    'rotulo' => 'KYC de empresa · '.count($cnpjs).' CNPJ(s)',
                    'kyc' => ['partes' => $partes],
                    'finalidade_sensivel' => in_array('cobrancas', $partes, true) ? ComposicaoKycEmpresa::FINALIDADE : null,
                    'total_confirmado' => (float) $extra['total_confirmado'],
                    'origem' => TelaOrigemConsulta::daRequisicao($request),
                ])['lote']->id;
            });
        } catch (SaldoInsuficiente $e) {
            return response()->json(['success' => false, 'error' => ($e->motivo ?? 'Saldo insuficiente.')
                .' São necessários R$ '.number_format($e->valorNecessario, 2, ',', '.')
                .' e há R$ '.number_format($e->saldoDisponivel, 2, ',', '.').'.'], 402);
        }

        return response()->json(['success' => true, 'redirect_url' => route('app.consulta.kyc.resultado', ['lote' => $loteId])]);
    }

    private function conta(): Account
    {
        $conta = Auth::user()->accountOwner()->ownedAccount;
        abort_if($conta === null, 422, 'Conta sem titular.');

        return $conta;
    }

    /**
     * Lista e partes, iguais na cotação e na execução.
     *
     * @return array{cnpjs: list<string>, partes: list<string>}
     */
    private function pedido(Request $request): array
    {
        $dados = $request->validate([
            'cnpjs' => 'required|string|max:60000',
            'partes' => 'required|array|min:1',
            'partes.*' => 'string|in:'.implode(',', ComposicaoKycEmpresa::PARTES_PAGAS),
        ], [
            'cnpjs.required' => 'Cole ao menos um CNPJ.',
            'partes.required' => 'Marque ao menos uma parte.',
            'partes.*.in' => 'Parte desconhecida.',
        ]);
        $partes = array_values(array_intersect(ComposicaoKycEmpresa::PARTES_PAGAS, $dados['partes']));

        if (in_array('cobrancas', $partes, true) && ExigeDeposito::bloqueada('quod_restritivo_acoes', (int) Auth::id())) {
            throw ValidationException::withMessages(['partes' => 'Cobranças e negativações só abre depois do primeiro depósito. Desmarque para continuar.']);
        }

        $cnpjs = $invalidos = [];
        foreach (preg_split('/\R/u', $dados['cnpjs'], -1, PREG_SPLIT_NO_EMPTY) as $linha) {
            if (($linha = trim($linha)) === '') {
                continue;
            }
            // Um ou mais CNPJs por linha, com ou sem máscara, e o nome ao lado.
            $formato = '~(?<![0-9A-Za-z])[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}/?[0-9A-Z]{4}-?\d{2}(?![0-9A-Za-z])~';
            preg_match_all($formato, $linha, $achados);
            // Sobra com cara de documento é CNPJ digitado errado: não pode sumir calado.
            if ($achados[0] === [] || preg_match('~\d{8}|\d{2}\.\d{3}\.\d{3}~', (string) preg_replace($formato, ' ', $linha))) {
                $invalidos[] = $linha;

                continue;
            }
            foreach ($achados[0] as $achado) {
                $cnpj = (string) Documento::normalizar($achado);
                Cnpj::valido($cnpj) ? $cnpjs[$cnpj] = true : $invalidos[] = $achado;
            }
        }

        if ($invalidos !== []) {
            throw ValidationException::withMessages(['cnpjs' => 'CNPJ inválido: '.implode(', ', array_slice($invalidos, 0, 5))
                .(count($invalidos) > 5 ? ' e mais '.(count($invalidos) - 5) : '').'. Só CNPJ.']);
        }
        if ($cnpjs === [] || count($cnpjs) > self::MAX_CNPJS) {
            throw ValidationException::withMessages(['cnpjs' => $cnpjs === []
                ? 'Cole ao menos um CNPJ.' : 'São no máximo '.self::MAX_CNPJS.' CNPJs por vez.']);
        }

        // Chave só de dígitos vira int no array do PHP.
        return ['cnpjs' => array_map('strval', array_keys($cnpjs)), 'partes' => $partes];
    }
}
