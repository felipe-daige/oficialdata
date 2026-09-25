<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\ConsultaResultado;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FonteReconciliavelPorLista;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Collection;

/**
 * A fila de "não sabemos se o cartório protocolou" — o que sobra quando a reconciliação automática
 * não conseguiu resposta.
 *
 * 🔴 **Este é o caso que ainda custa dinheiro.** Quando o `605` acontece e o `matric/lista`
 * responde, o desfecho é fechado na hora: achou protocolo ⇒ entrega; não achou ⇒ estorna e avisa
 * que nada foi cobrado. Mas quando a lista está muda (portal fora, login recusado, dois candidatos
 * ambíguos), o cliente é estornado sob incerteza — e se o pedido EXISTIA, o emolumento saiu do
 * nosso caixa e o documento fica órfão, sem ninguém para procurá-lo.
 *
 * Até 2026-08-21 esse caso ia para um `Log::warning` que ninguém lê. A dúvida existia e não tinha
 * dono. Aqui ela vira lista consultável: o sweep tenta de novo (a origem costuma voltar), e o que
 * não resolver aparece para o admin em vez de evaporar.
 *
 * O estado mora no próprio `_fontes_erro[fonte]`, não em tabela nova — é atributo da falha, e uma
 * tabela paralela precisaria ser mantida em sincronia com ela.
 *
 * | Marca | Significado |
 * |---|---|
 * | sem `reconciliado` | dúvida ABERTA — ninguém conseguiu conferir ainda |
 * | `reconciliado: true` | conferido: a origem disse que não protocolou nada. Encerrado |
 * | `reconciliacao_tentativas: N` | quantas vezes o sweep já tentou |
 * | `reconciliacao_desistiu: true` | teto de tentativas batido — precisa de humano |
 */
class DuvidasReconciliacaoCartorio
{
    /**
     * Quantas vezes o sweep tenta antes de entregar a dúvida ao humano.
     *
     * Não é para durar: cada tentativa custa R$ 0,20 e o que ela espera é a origem voltar. Se em
     * `TETO_TENTATIVAS` rodadas o portal não respondeu, ou a ambiguidade não se desfez, mais uma
     * chamada não vai desempatar — o que falta é alguém abrir o portal e olhar.
     */
    public const TETO_TENTATIVAS = 6;

    public function __construct(private FonteRegistry $registry) {}

    /**
     * Dúvidas em aberto, mais antigas primeiro.
     *
     * @param  bool  $incluirDesistidas  true = também as que já bateram o teto (a fila do admin)
     * @return Collection<int, array{resultado: ConsultaResultado, fonte: string, tentativas: int, desistiu: bool}>
     */
    public function abertas(bool $incluirDesistidas = false, int $limite = 200): Collection
    {
        $chaves = $this->chavesReconciliaveis();

        if ($chaves === []) {
            return collect();
        }

        // Filtro grosso no banco (a linha tem ALGUMA falha registrada), refinado em PHP: o shape de
        // `_fontes_erro` é um mapa chaveado por fonte, e replicar em SQL a leitura de código/marcas
        // de cada entrada renderia pouco — a fila é curta por construção.
        //
        // `jsonb_exists` e não `LIKE`: a coluna é jsonb e o `LIKE` só funciona por cast implícito do
        // Postgres — casaria também um `_fontes_erro` que aparecesse dentro de um VALOR de texto.
        // O `?` do operador nativo colidiria com o placeholder do PDO, daí a função.
        return ConsultaResultado::query()
            ->whereNotNull('resultado_dados')
            ->whereRaw("jsonb_exists(resultado_dados, '_fontes_erro')")
            ->orderBy('consultado_em')
            ->limit($limite)
            ->get()
            ->flatMap(function (ConsultaResultado $resultado) use ($chaves, $incluirDesistidas) {
                $erros = (array) (((array) $resultado->resultado_dados)['_fontes_erro'] ?? []);
                $itens = [];

                foreach ($erros as $chave => $erro) {
                    if (! in_array($chave, $chaves, true) || ! is_array($erro)) {
                        continue;
                    }

                    // Só o `605` e a resposta muda (`0`, corpo sem JSON — lote #773) são ambíguos
                    // quanto ao emolumento. Um `620` de recusa já declarou que não houve desconto
                    // de créditos, e um `608` nunca chegou a protocolar.
                    if (! in_array((int) ($erro['codigo'] ?? -1), [605, 0], true)) {
                        continue;
                    }

                    // Já conferido: a origem respondeu e a dúvida acabou.
                    if (($erro['reconciliado'] ?? false) === true) {
                        continue;
                    }

                    $desistiu = ($erro['reconciliacao_desistiu'] ?? false) === true;

                    if ($desistiu && ! $incluirDesistidas) {
                        continue;
                    }

                    $itens[] = [
                        'resultado' => $resultado,
                        'fonte' => $chave,
                        'tentativas' => (int) ($erro['reconciliacao_tentativas'] ?? 0),
                        'desistiu' => $desistiu,
                    ];
                }

                return $itens;
            });
    }

    /**
     * O imóvel que foi pedido, para casar contra a lista da origem.
     *
     * Vem do `_alvo_contexto`, que passou a guardar os `imovel_*` em 2026-08-21. Lote anterior a
     * isso devolve `[]` — sem os identificadores não há casamento possível, e chutar seria pior que
     * não conferir. ⚠️ São exatamente esses lotes velhos que ficam para sempre na fila do admin: a
     * conferência deles é manual, pelo portal.
     *
     * @return array{matricula?:string,cartorio?:string,municipio?:string,uf?:string}
     */
    public function imovelDe(ConsultaResultado $resultado): array
    {
        $contexto = (array) (((array) $resultado->resultado_dados)['_alvo_contexto'] ?? []);

        $imovel = array_filter([
            'matricula' => trim((string) ($contexto['imovel_matricula'] ?? '')),
            'cartorio' => trim((string) ($contexto['imovel_cartorio'] ?? '')),
            'municipio' => trim((string) ($contexto['imovel_municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($contexto['imovel_uf'] ?? ''))),
        ], fn ($v) => $v !== '');

        // Matrícula e cartório são o mínimo do casamento — sem os dois, não é um imóvel conferível.
        return isset($imovel['matricula'], $imovel['cartorio']) ? $imovel : [];
    }

    /**
     * Registra o desfecho de uma tentativa de conferência.
     *
     * @param  bool  $conferido  a origem respondeu (achando ou não o pedido)
     */
    public function registrarTentativa(ConsultaResultado $resultado, string $chave, bool $conferido): void
    {
        $dados = (array) $resultado->resultado_dados;
        $erro = (array) ($dados['_fontes_erro'][$chave] ?? []);

        if ($erro === []) {
            return;
        }

        if ($conferido) {
            $erro['reconciliado'] = true;
            unset($erro['reconciliacao_desistiu']);
        } else {
            $tentativas = (int) ($erro['reconciliacao_tentativas'] ?? 0) + 1;
            $erro['reconciliacao_tentativas'] = $tentativas;

            if ($tentativas >= self::TETO_TENTATIVAS) {
                $erro['reconciliacao_desistiu'] = true;
            }
        }

        $dados['_fontes_erro'][$chave] = $erro;
        $resultado->resultado_dados = $dados;
        $resultado->save();
    }

    /** Fontes que sabem se reconciliar E cuja repetição custa na origem. */
    private function chavesReconciliaveis(): array
    {
        return collect($this->registry->todas())
            ->filter(fn ($fonte) => $fonte instanceof FonteReconciliavelPorLista && $fonte instanceof FonteNaoIdempotente)
            ->map(fn ($fonte) => $fonte->chave())
            ->values()
            ->all();
    }
}
