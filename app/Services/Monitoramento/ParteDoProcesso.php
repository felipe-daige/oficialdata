<?php

namespace App\Services\Monitoramento;

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProcessoVinculo;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Decide em QUE PASTA um processo nasce — cliente, participante ou empresa própria.
 *
 * ## Por que existe (2026-09-16)
 *
 * Processo sem parte é processo sem dono: `Processo::chaveDeVarredura()` manda ele para
 * `avulso{id}`, ou seja **uma chamada paga por processo** em vez de uma por parte;
 * `ProcessosController::vigilanciaDaParte()` devolve null e a prévia de desmonitorar deixa de
 * avisar que a parte está vigiada; o grupo não abre como `?alvo=` e não entra em cruzamento de BI.
 *
 * Em produção isso não era hipótese. O user 1 tinha 3 processos órfãos — de 5 monitorados — e os
 * três eram **apensos do mesmo processo pai**, que estava na pasta do participante 6225. Nasceram
 * do botão "Monitorar também" do card de apensos, cujo POST manda só `numero` e
 * `preco_confirmado`. A pasta certa estava a uma relação de distância o tempo todo.
 *
 * ## A escada
 *
 * 1. `participante_id` escolhido → precisa ser do usuário.
 * 2. `cliente_id` escolhido → idem.
 * 3. **Herda do processo principal** quando o número é apenso/apensado de algo que já está no
 *    acervo. É o degrau que conserta o bug, e o único que custa uma query a mais.
 * 4. `$semPastaPermitido` → **sem pasta** (`ORIGEM_SEM_PASTA`): `cliente_id` e `participante_id`
 *    nulos, e a empresa própria NÃO entra.
 * 5. Empresa própria (`GarantirEmpresaPropria`, que cria de `cnpj ?? cpf` se faltar).
 * 6. Nada → recusa, com mensagem que diz o que fazer.
 *
 * 🔴 **Revisão de 2026-10-21 (decisão do Felipe):** a pasta obrigatória de 2026-09-16 foi revertida
 * para o ato de colar vários números e para o modal de um número ("Buscar e monitorar"): o cliente
 * passou a ser opcional. Quem chama com `$semPastaPermitido = true` aceita o processo órfão de
 * propósito. O degrau da empresa própria é pulado porque a varredura buscaria pelo documento do
 * escritório, que não é parte desses processos. A herança do apenso (degrau 3) continua valendo.
 *
 * 🔴 **Id de outra conta é ERRO, não `null`.** Até 2026-09-16 `ProcessosController::monitorar`
 * zerava em silêncio o `cliente_id` que não fosse do usuário — o vínculo sumia, o processo nascia
 * órfão e ninguém ficava sabendo. Descartar dado é pior que recusar.
 */
class ParteDoProcesso
{
    public const ERRO_OUTRA_CONTA = 'parte_de_outra_conta';

    public const ERRO_SEM_PARTE = 'sem_parte';

    public const ORIGEM_ESCOLHIDA = 'escolhida';

    public const ORIGEM_HERDADA = 'herdada_do_principal';

    public const ORIGEM_EMPRESA_PROPRIA = 'empresa_propria';

    public const ORIGEM_SEM_PASTA = 'sem_pasta';

    public function __construct(private GarantirEmpresaPropria $empresaPropria) {}

    /**
     * Resolve a pasta para um ato INTERATIVO (tem usuário na frente, então pode recusar).
     *
     * @param  string|null  $numeroCnj  habilita o degrau 3; null pula a herança (usado quando a
     *                                  escolha é explicitamente humana, como em "Vincular a cliente")
     * @param  bool  $semPastaPermitido  true = cliente opcional (2026-10-21): sem escolha nem
     *                                   herança devolve ok(null, null), sem empresa própria
     * @return array{ok: bool, erro: ?string, codigo: ?string, participante_id: ?int, cliente_id: ?int, origem: ?string}
     */
    public function resolver(
        User $user,
        ?int $participanteId = null,
        ?int $clienteId = null,
        ?string $numeroCnj = null,
        bool $semPastaPermitido = false,
    ): array {
        if ($participanteId !== null) {
            return Participante::where('user_id', $user->id)->whereKey($participanteId)->exists()
                ? $this->ok($participanteId, null, self::ORIGEM_ESCOLHIDA)
                : $this->recusa(
                    self::ERRO_OUTRA_CONTA,
                    'A parte escolhida não pertence à sua conta.',
                );
        }

        if ($clienteId !== null) {
            return Cliente::where('user_id', $user->id)->whereKey($clienteId)->exists()
                ? $this->ok(null, $clienteId, self::ORIGEM_ESCOLHIDA)
                : $this->recusa(
                    self::ERRO_OUTRA_CONTA,
                    'O cliente escolhido não pertence à sua conta.',
                );
        }

        if ($numeroCnj !== null && ($herdado = $this->doProcessoPrincipal($user->id, $numeroCnj)) !== null) {
            return $this->ok($herdado['participante_id'], $herdado['cliente_id'], self::ORIGEM_HERDADA);
        }

        if ($semPastaPermitido) {
            return $this->ok(null, null, self::ORIGEM_SEM_PASTA);
        }

        if ($propria = $this->empresaPropria->execute($user)) {
            return $this->ok(null, $propria->id, self::ORIGEM_EMPRESA_PROPRIA);
        }

        return $this->recusa(
            self::ERRO_SEM_PARTE,
            'Escolha o cliente ou a parte deste processo. Sem isso ele fica fora das pastas '
            .'e cada verificação é cobrada separadamente.',
        );
    }

    /**
     * Versão para a FILA: nunca recusa e nunca lança.
     *
     * Um job não tem para quem devolver 422, e jogar fora um processo que a origem já entregou
     * (chamada paga) para punir a falta de pasta seria trocar um defeito de cadastro por perda de
     * dado. Roda só os degraus 3 e 4; sem saída, registra e deixa null — a linha ainda é gravada e
     * cai no balde "Sem vínculo", de onde o usuário conserta.
     *
     * @return array{0: ?int, 1: ?int} `[participante_id, cliente_id]`
     */
    public function paraPersistencia(int $userId, string $numeroCnj): array
    {
        if (($herdado = $this->doProcessoPrincipal($userId, $numeroCnj)) !== null) {
            return [$herdado['participante_id'], $herdado['cliente_id']];
        }

        $user = User::find($userId);

        if ($user && ($propria = $this->empresaPropria->execute($user))) {
            return [null, $propria->id];
        }

        Log::warning('Processo novo sem parte e sem empresa própria — nasceu em "Sem vínculo"', [
            'user_id' => $userId,
            'numero_cnj' => $numeroCnj,
        ]);

        return [null, null];
    }

    /**
     * Versão para a CARTEIRA DA OAB (DJEN e relação do tribunal): só o degrau 3.
     *
     * 🔴 Sem empresa própria, de propósito: processo achado pela OAB é de cliente do advogado, e
     * arquivá-lo na pasta do escritório misturaria processo de terceiro com o da empresa — a mesma
     * razão de não existir backfill automático do balde "Sem vínculo". Sem principal com pasta,
     * fica `[null, null]` e o usuário vincula pela tela.
     *
     * @return array{0: ?int, 1: ?int} `[participante_id, cliente_id]`
     */
    public function paraCarteiraOab(int $userId, string $numeroCnj): array
    {
        $herdado = $this->doProcessoPrincipal($userId, $numeroCnj);

        return [$herdado['participante_id'] ?? null, $herdado['cliente_id'] ?? null];
    }

    /**
     * Pasta herdada pelo processo que a carteira da OAB acabou de criar. Processo que já existia
     * fica como está: a pasta dele foi decidida antes, às vezes pelo próprio usuário.
     */
    public function herdarNaCarteiraOab(Processo $processo): void
    {
        if (! $processo->wasRecentlyCreated || $processo->participante_id !== null || $processo->cliente_id !== null) {
            return;
        }

        [$participanteId, $clienteId] = $this->paraCarteiraOab((int) $processo->user_id, (string) $processo->numero_cnj);

        if ($participanteId !== null || $clienteId !== null) {
            $processo->update(['participante_id' => $participanteId, 'cliente_id' => $clienteId]);
        }
    }

    /**
     * Parte do processo ao qual ESTE número está apensado (ou que está apensado a ele).
     *
     * Os dois sentidos de `processo_vinculos` servem: apenso e principal são o mesmo litígio para
     * quem acompanha, e é por isso que o produto oferece "Monitorar também" ali. O `processo_id`
     * do vínculo é sempre um processo do acervo — o `whereHas` confirma que é do MESMO usuário,
     * porque id de tabela global sem escopo do dono é como se vaza dado entre contas.
     *
     * @return array{participante_id: ?int, cliente_id: ?int}|null
     */
    private function doProcessoPrincipal(int $userId, string $numeroCnj): ?array
    {
        $numero = Processo::normalizarNumero($numeroCnj);

        if ($numero === '') {
            return null;
        }

        $principal = ProcessoVinculo::query()
            ->where('numero_cnj', $numero)
            ->whereHas('processo', fn ($q) => $q->where('user_id', $userId))
            ->with('processo:id,participante_id,cliente_id')
            ->get()
            ->pluck('processo')
            ->first(fn ($p) => $p?->participante_id !== null || $p?->cliente_id !== null);

        return $principal === null ? null : [
            'participante_id' => $principal->participante_id,
            'cliente_id' => $principal->cliente_id,
        ];
    }

    /** @return array{ok: true, erro: null, codigo: null, participante_id: ?int, cliente_id: ?int, origem: string} */
    private function ok(?int $participanteId, ?int $clienteId, string $origem): array
    {
        return [
            'ok' => true,
            'erro' => null,
            'codigo' => null,
            'participante_id' => $participanteId,
            'cliente_id' => $clienteId,
            'origem' => $origem,
        ];
    }

    /** @return array{ok: false, erro: string, codigo: string, participante_id: null, cliente_id: null, origem: null} */
    private function recusa(string $codigo, string $mensagem): array
    {
        return [
            'ok' => false,
            'erro' => $mensagem,
            'codigo' => $codigo,
            'participante_id' => null,
            'cliente_id' => null,
            'origem' => null,
        ];
    }
}
