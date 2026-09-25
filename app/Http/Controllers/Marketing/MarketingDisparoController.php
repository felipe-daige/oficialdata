<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Marketing\DisparoBoasVindasService;
use App\Support\AccountContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Mutirão de boas-vindas: a prévia e o disparo.
 *
 * Duas rotas porque **confirmar é parte da operação**, não enfeite. A prévia mostra quem recebe, o
 * texto exato de cada um e quem fica de fora com o motivo; o disparo só acontece depois de alguém
 * ter olhado essa lista. Num envio único o erro aparece na hora — num lote, o erro que ninguém vê
 * é o caro, e o destinatário é gente de verdade com o número do negócio no remetente.
 *
 * Os freios contra ban não moram aqui: jitter em {@see DisparoBoasVindasService}, janela, teto
 * diário e serialização em {@see \App\Jobs\EnviarBoasVindasLeadJob}. Ver `config/marketing.php`.
 */
class MarketingDisparoController extends Controller
{
    public function __construct(private readonly DisparoBoasVindasService $disparo) {}

    /** O que vai acontecer se confirmar. Não envia, não agenda, não chama a origem. */
    public function previa(Request $request)
    {
        $dados = $this->validar($request);

        return response()->json($this->disparo->preparar($dados['leads'], $this->ator()));
    }

    public function disparar(Request $request)
    {
        $dados = $this->validar($request);

        return response()->json($this->disparo->disparar($dados['leads'], $this->ator()));
    }

    /**
     * `leads` tem de vir com pelo menos um id. O teto do lote é aplicado no serviço (e não aqui)
     * de propósito: o corte é silencioso e informado na resposta, não um erro de formulário — quem
     * marcou 60 numa fila de 60 não errou, só vai precisar de dois dias.
     *
     * @return array{leads: array<int, int>}
     */
    private function validar(Request $request): array
    {
        return $request->validate([
            'leads' => ['required', 'array', 'min:1'],
            'leads.*' => ['integer'],
        ]);
    }

    /**
     * Quem está abordando. 🔴 O ATOR, nunca `Auth::user()`: `/app/marketing/*` não está na lista
     * de rotas pessoais do `ResolveAccountContext`, que ali troca o usuário da request pelo DONO
     * da conta — o lote sairia assinado e registrado no nome de outra pessoa.
     */
    private function ator(): \App\Models\User
    {
        $ator = app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : Auth::user();

        abort_if($ator === null, 403);

        return $ator;
    }
}
