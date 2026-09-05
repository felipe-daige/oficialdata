<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CartorioDocumentoPedido;
use Illuminate\Support\Str;

/**
 * Memória de pedidos de cartório da nossa conta PJ, para **recusar a venda antes de debitar**.
 *
 * O RI Digital bloqueia um segundo pedido da mesma matrícula no mesmo cartório enquanto o anterior
 * está vigente, e o bloqueio vale para a conta inteira — não por cliente. Até aqui o sistema só
 * descobria isso depois de cobrar: a recusa vem `620` faturado, o valor volta por estorno e o
 * cliente fica sem documento. Aconteceu três vezes seguidas (lotes #298 a #300, R$ 132,00).
 *
 * 🔴 **A janela é uma suposição, não uma medição.** O link do documento expira em ~7 dias e o
 * default segue essa pista; ninguém mediu quanto tempo o ONR mantém o bloqueio. Errar para mais
 * recusa venda legítima, errar para menos reabre o laço de cobrar-e-estornar — por isso é
 * `config('consultas.registradores.janela_bloqueio_dias')`, ajustável sem deploy de código quando
 * alguém finalmente medir.
 */
class RegistroPedidosCartorio
{
    public function janelaDias(): int
    {
        return max(1, (int) config('consultas.registradores.janela_bloqueio_dias', 7));
    }

    /**
     * O pedido vigente que impede uma nova venda deste imóvel, ou `null` se o caminho está livre.
     *
     * @param  array  $imovel  matricula, cartorio, municipio, uf (o shape de `contextoPedido()`)
     */
    public function vigente(string $documento, array $imovel): ?CartorioDocumentoPedido
    {
        $chave = $this->chave($imovel);

        if ($chave === null) {
            return null;
        }

        return CartorioDocumentoPedido::query()
            ->where('documento', $documento)
            ->where('uf', $chave['uf'])
            ->where('municipio_slug', $chave['municipio_slug'])
            ->where('cartorio', $chave['cartorio'])
            ->where('matricula', $chave['matricula'])
            ->where('observado_em', '>=', now()->subDays($this->janelaDias()))
            ->latest('observado_em')
            ->first();
    }

    /**
     * Registra que este imóvel foi pedido (ou recusado por duplicidade) — o que fecha a venda
     * seguinte na janela.
     *
     * Nunca lança: é efeito colateral de contabilidade num fluxo onde o dinheiro já se moveu. Uma
     * falha aqui não pode derrubar um pedido pago nem impedir um estorno — o pior caso é o laço
     * antigo (cobrar e estornar), que é exatamente o que o sistema já sabia fazer.
     */
    public function registrar(
        string $documento,
        array $imovel,
        int $userId,
        string $origem,
        ?string $numeroPedido = null,
        ?int $loteId = null,
    ): ?CartorioDocumentoPedido {
        $chave = $this->chave($imovel);

        if ($chave === null) {
            return null;
        }

        try {
            return CartorioDocumentoPedido::create($chave + [
                'documento' => $documento,
                'user_id' => $userId,
                'origem' => $origem,
                'numero_pedido' => $numeroPedido,
                'consulta_lote_id' => $loteId,
                'observado_em' => now(),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('RegistroPedidosCartorio: falha ao registrar', [
                'documento' => $documento, 'origem' => $origem, 'erro' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Normaliza o imóvel para a forma que a busca usa. `null` quando falta o que identifica o
     * documento — sem matrícula ou sem cartório não há bloqueio a registrar nem a consultar.
     *
     * @return array{uf:string,municipio:string,municipio_slug:string,cartorio:int,matricula:string}|null
     */
    private function chave(array $imovel): ?array
    {
        $matricula = $this->normalizarMatricula($imovel['matricula'] ?? '');
        // Só dígitos, sem zeros à esquerda: é assim que o contrato do portal recebe, e "01" e "1"
        // são o mesmo cartório — guardar os dois jeitos criaria um bloqueio que não bloqueia.
        $cartorio = (int) ltrim(preg_replace('/\D/', '', (string) ($imovel['cartorio'] ?? '')) ?: '0', '0');
        $municipio = trim((string) ($imovel['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($imovel['uf'] ?? '')));

        if ($matricula === '' || $cartorio <= 0 || $municipio === '' || $uf === '') {
            return null;
        }

        return [
            'uf' => $uf,
            'municipio' => $municipio,
            'municipio_slug' => Str::slug($municipio),
            'cartorio' => $cartorio,
            'matricula' => $matricula,
        ];
    }

    /**
     * A matrícula como CHAVE de bloqueio: só dígitos, sem zeros à esquerda.
     *
     * 🔴 O gate inteiro depende disto. A validação do POST aceita `.`, `-` e `/` (fazem parte da
     * grafia de outros identificadores de imóvel), então "21916", "21.916" e "021916" chegam como
     * três strings diferentes para o MESMO imóvel. Sem normalizar, o usuário barrado redigita com um
     * ponto, passa pelo gate, e o ONR devolve o mesmo `620` faturado — reabrindo exatamente o ciclo
     * cobrar-recusar-estornar que esta tabela existe para fechar.
     *
     * Guarda o CNM (Código Nacional de Matrícula, 100% numérico com dígito verificador) e o número
     * simples sob a mesma regra — os dois são dígitos na origem.
     */
    private function normalizarMatricula(mixed $matricula): string
    {
        $digitos = preg_replace('/\D/', '', (string) $matricula) ?? '';

        return ltrim($digitos, '0');
    }
}
