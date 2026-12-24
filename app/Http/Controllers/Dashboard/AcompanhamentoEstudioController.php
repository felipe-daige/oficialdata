<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\MonitoramentoAssinatura;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\CadastroAlvoConsulta;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\PontePessoaEstudio;
use App\Services\Monitoramento\MonitoramentoEstudio;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Support\AccountContext;
use App\Support\Documento;
use App\Support\FrequenciaMonitoramento;
use App\Support\Monitoramento\LeituraProcessos;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AcompanhamentoEstudioController extends Controller
{
    public function __construct(
        private EstudioController $estudio,
        private AccountContext $conta,
        private PontePessoaEstudio $ponte,
        private CadastroAlvoConsulta $cadastro,
        private CatalogoFontesAvulsas $catalogo,
        private MonitoramentoEstudio $painel,
        private PrecoMonitoramento $preco,
        private EntitlementService $entitlements,
        private MonitoramentoController $monitoramento,
    ) {}

    public function cotar(Request $request): JsonResponse
    {
        $this->estudio->conta();
        $dados = $this->validar($request);

        return LeituraProcessos::durante(function () use ($dados) {
            [$alvo, $assinatura] = $this->alvo($dados);

            return response()->json($this->cotacao($dados, $alvo, $assinatura))
                ->header('Cache-Control', 'private, no-store');
        });
    }

    public function salvar(Request $request): JsonResponse
    {
        $this->estudio->conta();
        $dados = $this->validar($request, salvar: true);
        $user = $this->conta->owner();

        return DB::transaction(function () use ($dados, $user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            [$alvo, $existente] = $this->alvo($dados);
            if (($dados['assinatura_id'] ?? null) != $existente?->id) {
                return response()->json([
                    'codigo' => 'assinatura_mudou', 'error' => 'O acompanhamento mudou. Confira a seleção atual.',
                ], 409);
            }

            $cotacao = LeituraProcessos::durante(fn () => $this->cotacao($dados, $alvo, $existente));
            if ($cotacao['fontes_barradas']) {
                return response()->json([
                    'error' => 'Revise as fontes selecionadas.',
                    'fontes_barradas' => $cotacao['fontes_barradas'],
                ], 422);
            }
            if ($cotacao['excesso'] > 0 || (float) $dados['preco_confirmado'] !== $cotacao['total']) {
                return response()->json(['error' => 'O preço ou o limite mudou. Confira o novo orçamento.'], 409);
            }

            $fontes = $cotacao['selecionadas'];
            $manterPlano = $this->manterPlano($existente, $fontes);
            if ($existente && ! $manterPlano && $cotacao['total'] <= 0) {
                return response()->json(['error' => 'Selecione ao menos uma consulta paga.'], 422);
            }

            $frequencia = $cotacao['frequencia'];
            $pedido = Request::create('/', 'POST', compact('frequencia', 'fontes'));
            if ($existente) {
                if ($existente->frequencia !== $frequencia || $fontes !== $this->painel->fontes($existente)) {
                    $resposta = $this->monitoramento->alterarFrequencia($pedido, $existente->id, $manterPlano ? null : $fontes);
                    if (! $resposta->isSuccessful()) {
                        return $resposta;
                    }
                }
                $assinatura = $existente->refresh();
            } else {
                // Uma recusa reverte também a resolução do cadastro interno pela ponte.
                $registro = $this->ponte->lote($this->conta, [[
                    'id' => $alvo['id'], 'documento' => $alvo['documento'], 'nome' => $alvo['nome'],
                ]], false, null, $dados['finalidade'] ?? null, clienteSemEmpresa: true)['encontrados'][0];
                $pedido->merge([$registro['tipo'].'_id' => $registro['id']]);
                $resposta = $this->monitoramento->criarAssinatura($pedido, $this->primeiraRotina(), $alvo['tipo']);
                if (! $resposta->isSuccessful()) {
                    throw new HttpResponseException($resposta);
                }
                $assinatura = MonitoramentoAssinatura::findOrFail($resposta->getData(true)['assinatura_id']);
            }

            $agenda = $assinatura->proxima_execucao_em?->copy()->timezone('America/Sao_Paulo');
            $hora = $this->primeiraRotina()->timezone('America/Sao_Paulo')->format('H:i');

            return response()->json([
                'id' => $assinatura->id,
                'mudou' => $existente !== null,
                'primeira' => $assinatura->status === 'pausado' ? 'Ao Retomar' : ($agenda?->format('d/m/Y, \à\s H:i') ?? 'A Agendar'),
                'proximas' => match (true) {
                    $assinatura->status === 'pausado' => 'Pausado',
                    $assinatura->frequencia_dias === 1 => 'Todo dia, às '.$hora,
                    default => 'A cada '.$assinatura->frequencia_dias.' dias, às '.$hora,
                },
                'total' => $cotacao['total'],
                'fontes' => array_map($this->nomeFonte(...), $fontes),
            ]);
        }, 3);
    }

    private function validar(Request $request, bool $salvar = false): array
    {
        return $request->validate([
            'id' => ['nullable', 'integer', 'min:1', 'required_without:documento'],
            'documento' => ['nullable', 'string', 'max:32', 'required_without:id'],
            'nome' => ['nullable', 'string', 'max:255'],
            'assinatura_id' => ['nullable', 'integer', 'min:1'],
            'frequencia' => [$salvar ? 'required' : 'nullable', Rule::in(array_keys(FrequenciaMonitoramento::DIAS))],
            'fontes' => [$salvar ? 'required' : 'nullable', 'array', 'max:250'],
            'fontes.*' => ['required', 'string', 'max:120', 'distinct'],
            'finalidade' => ['nullable', 'string', 'max:2000'],
            'preco_confirmado' => [$salvar ? 'required' : 'nullable', 'numeric', 'min:0'],
        ]);
    }

    private function alvo(array $dados): array
    {
        $user = $this->conta->owner();
        $local = $this->ponte->lote($this->conta, [Arr::only($dados, ['id', 'documento'])], true, null, null);
        $registro = $local['encontrados'][0] ?? null;
        $documento = ($registro ?? $local['nao_encontrados'][0])['documento'];
        $ficha = DB::table('pessoas')->where(['user_id' => $user->id, 'documento' => $documento])->first(['id', 'nome']);
        $assinatura = $registro ? MonitoramentoAssinatura::query()
            ->with(['plano', 'user'])->where('user_id', $user->id)
            ->where($registro['tipo'].'_id', $registro['id'])
            ->where('modo', MonitoramentoAssinatura::MODO_FREQUENCIA)
            ->whereIn('status', ['ativo', 'pausado'])->latest('id')->first() : null;

        return [[
            'id' => $ficha?->id,
            'documento' => $documento,
            'formatado' => Documento::formatar($documento),
            'tipo' => Documento::ehCpf($documento) ? 'PF' : 'PJ',
            'nome' => $ficha?->nome ?: ($registro['nome'] ?? null) ?: ($dados['nome'] ?? null),
            'exige_finalidade' => ! $registro && Documento::ehCpf($documento),
        ], $assinatura];
    }

    private function cotacao(array $dados, array $alvo, ?MonitoramentoAssinatura $assinatura): array
    {
        $user = $this->conta->owner();
        $inicial = ! array_key_exists('fontes', $dados);
        $frequencia = $dados['frequencia'] ?? $assinatura?->frequencia ?? 'mensal';
        $selecionadas = $dados['fontes'] ?? ($assinatura ? $this->painel->fontes($assinatura) : []);
        $dias = FrequenciaMonitoramento::DIAS[$frequencia];
        $selecionadas = array_values($selecionadas);
        $manterPlano = $this->manterPlano($assinatura, $selecionadas);
        $barradas = $manterPlano ? [] : $this->fontesBarradas($selecionadas, $alvo['tipo'], $user);
        $precos = $barradas || ! $selecionadas || $manterPlano
            ? ['total' => $manterPlano ? $assinatura->custoUnitarioCiclo($this->catalogo) : 0, 'precos' => []]
            : $this->catalogo->precificar($selecionadas, $user->id);
        $total = $this->preco->projetarCicloMensal($precos['total'], $dias);

        $limite = $this->entitlements->consumptionCap($user);
        $usado = $this->projecaoDaCarteira($user, $assinatura?->id);
        $aAcrescentar = $assinatura?->status === 'pausado' ? 0 : $total;
        $excesso = $limite > 0 && $aAcrescentar > 0 ? max(0, round($usado + $aAcrescentar - $limite, 2)) : 0;

        $cotacao = [
            'alvo' => $alvo,
            'assinatura_id' => $assinatura?->id,
            'frequencia' => $frequencia,
            'selecionadas' => $selecionadas,
            'fontes_barradas' => $this->catalogo->descreverNaoMonitoraveis($barradas),
            'precos' => array_map(fn ($valor) => $this->preco->projetarCicloMensal($valor, $dias), $precos['precos']),
            'total' => $total, 'limite' => $limite, 'usado' => $usado, 'excesso' => $excesso, 'pedido' => $aAcrescentar,
        ];
        if ($inicial) {
            $oferta = $this->fontesDisponiveis($alvo['tipo'], $user);
            $cotacao['fontes_total'] = count($oferta);

            // Fontes de assinaturas antigas fora da oferta continuam visíveis para poder removê-las.
            foreach (array_diff($selecionadas, array_keys($oferta)) as $chave) {
                $oferta[$chave] = $this->linhaFonte($chave, null, null);
            }
            $cotacao['fontes'] = array_values($oferta);
        }

        return $cotacao;
    }

    private function manterPlano(?MonitoramentoAssinatura $assinatura, array $fontes): bool
    {
        return $assinatura?->plano_id !== null
            && $fontes === $this->painel->fontes($assinatura);
    }

    private function fontesBarradas(array $fontes, string $tipo, User $user): array
    {
        $barradas = $this->catalogo->fontesNaoMonitoraveis($fontes, $tipo);
        $compraveis = $this->catalogo->chavesDisponiveis($tipo, $user->id);

        return $barradas + array_fill_keys(array_diff($fontes, $compraveis), 'indisponivel');
    }

    private function fontesDisponiveis(string $tipo, User $user): array
    {
        $itens = collect($this->catalogo->grupos($tipo, $user->id, true))->pluck('fontes')
            ->collapse()->where('selecionavel', true)->keyBy('chave');
        $barradas = $this->catalogo->fontesNaoMonitoraveis($itens->keys()->all(), $tipo);
        $oferta = [];
        foreach ($itens->except(array_keys($barradas)) as $chave => $item) {
            $unitario = $this->catalogo->precificar([$chave], $user->id);
            $oferta[$chave] = $this->linhaFonte($chave, $item['descricao'], (float) $unitario['total']);
        }

        return $oferta;
    }

    private function linhaFonte(string $chave, ?string $descricao, ?float $unitario): array
    {
        return [
            'chave' => $chave, 'nome' => $this->nomeFonte($chave), 'icone' => $this->painel->icone($chave),
            'descricao' => match ($chave) {
                'cadastro' => 'Mudança na situação cadastral',
                'protestos' => 'Protesto registrado ou cancelado',
                'cadin_nacional' => 'Mudança em dívida ativa',
                'cndt' => 'Mudança na regularidade trabalhista',
                'cnd_federal' => 'Mudança na regularidade federal',
                default => $descricao ? Str::words($descricao, 10, '…') : 'Mudanças nesta fonte',
            },
            'precos' => $unitario === null ? [] : array_map(fn ($dias) => $this->preco->projetarCicloMensal($unitario, $dias), FrequenciaMonitoramento::DIAS),
        ];
    }

    private function nomeFonte(string $chave): string
    {
        return \App\Support\NomeFonte::de($chave);
    }

    private function projecaoDaCarteira(User $user, ?int $exceto): float
    {
        $assinaturas = MonitoramentoAssinatura::query()->with(['plano', 'grupo' => fn ($q) => $q
            ->withCount(['participantes as membros_cnpj' => fn ($q) => $q->somenteCnpj()])])
            ->where('user_id', $user->id)->where('status', 'ativo')
            ->when($exceto, fn ($q) => $q->whereKeyNot($exceto))->get();

        return round($assinaturas->sum(function (MonitoramentoAssinatura $assinatura) use ($user) {
            $assinatura->setRelation('user', $user);
            $ciclo = round(($assinatura->grupo?->membros_cnpj ?? 1) * $assinatura->custoUnitarioCiclo($this->catalogo), 2);

            return $assinatura->ehRenovacao()
                ? round($ciclo * 30 / max(1, $assinatura->frequencia_dias), 2)
                : $this->preco->projetarCicloMensal($ciclo, $assinatura->frequencia_dias);
        }), 2);
    }

    private function primeiraRotina(): Carbon
    {
        $hoje = Carbon::now('UTC')->setTimeFromTimeString(MonitoramentoAssinatura::HORA_VARREDURA_RECORRENTE);

        return $hoje->isFuture() ? $hoje : $hoje->addDay();
    }
}
