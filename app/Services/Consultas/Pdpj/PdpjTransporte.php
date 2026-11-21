<?php

namespace App\Services\Consultas\Pdpj;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fila de arquivos até o atendente do PDPJ no rpa-1 (`docker/rpa/ferramentas/pdpj-atendente.mjs`),
 * que fala com o Portal de Serviços do CNJ pela sessão gov.br do Chrome `govbr-recuperacao`.
 * Mesmo desenho do {@see \App\Services\Consultas\Eproc\TjtoTransporte}: pedido em
 * `rpa/pdpj/pedidos`, resposta em `rpa/pdpj/respostas`, batimento em `rpa/pdpj/status.json`
 * (principal) e `rpa/pdpj/status-reserva.json` (segunda sessão, 19/11/2026).
 */
class PdpjTransporte
{
    private const RAIZ = 'rpa/pdpj';

    /**
     * Alguma instância do atendente com batimento recente e sonda aprovada. Desde 19/11/2026 são
     * duas sessões gov.br na mesma fila (principal no Chrome :90, reserva no :97), cada uma com seu
     * arquivo de status; a fonte só sai do plano quando TODAS caem.
     */
    public function disponivel(): bool
    {
        foreach ($this->batimentosRecentes() as $d) {
            if (($d['ok'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * A NOSSA sessão está válida, mesmo que o CNJ esteja respondendo erro (20/11/2026). Batimento
     * recente com sonda aprovada, ou sonda reprovada só por 5xx da origem (`sonda respondeu 503`): o
     * token segue valendo e quem está fora é o CNJ. É o que decide se o tribunal fica NO PLANO (e na
     * documentação); `disponivel()` continua decidindo se o pedido vai à fila agora.
     */
    public function sessaoValida(): bool
    {
        foreach ($this->batimentosRecentes() as $d) {
            if (($d['ok'] ?? false) === true || preg_match('/^sonda respondeu 5\d\d$/', (string) ($d['motivo'] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string, mixed>> batimentos das instâncias dentro de `batimento_max_s` */
    private function batimentosRecentes(): array
    {
        $disco = Storage::disk('local');
        $maxS = (int) config('consultas.providers.pdpj.batimento_max_s', 300);
        $recentes = [];
        foreach ((array) config('consultas.providers.pdpj.status_arquivos', ['status.json', 'status-reserva.json']) as $arquivo) {
            if (! preg_match('/^[\w.-]+\.json$/', (string) $arquivo)) {
                continue;
            }
            $d = json_decode((string) $disco->get(self::RAIZ.'/'.$arquivo), true);
            if (is_array($d) && isset($d['ts']) && abs(time() - (strtotime((string) $d['ts']) ?: 0)) <= $maxS) {
                $recentes[] = $d;
            }
        }

        return $recentes;
    }

    /**
     * Uma página da busca por documento num tribunal. `null` = atendente fora ou sem resposta.
     *
     * @return array{http?: int, corpo?: array<string, mixed>|null, erro?: string}|null
     */
    public function buscar(string $documento, string $jtr, ?string $searchAfter = null): ?array
    {
        if (! $this->disponivel()) {
            return null;
        }
        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ.'/pedidos/'.$id.'.json';
        $resposta = self::RAIZ.'/respostas/'.$id.'.json';
        $disco->put($pedido.'.tmp', json_encode(array_filter([
            'id' => $id, 'acao' => 'BUSCAR', 'documento' => $documento, 'jtr' => $jtr,
            'searchAfter' => $searchAfter, 'criado_em' => time(),
        ], fn ($v) => $v !== null)));
        $disco->move($pedido.'.tmp', $pedido);
        $limite = microtime(true) + (int) config('consultas.providers.pdpj.espera_s', 60);
        try {
            do {
                if ($disco->exists($resposta)) {
                    $r = json_decode((string) $disco->get($resposta), true);

                    return is_array($r) ? $r : null;
                }
                usleep(200000);
            } while (microtime(true) < $limite);

            return null;
        } finally {
            $disco->delete([$pedido, $resposta]);
        }
    }
}
