<?php

namespace App\Services\Consultas\Providers\Concerns;

use Illuminate\Http\Client\Response;

/**
 * Guarda a PÁGINA que a origem devolveu, junto do endereço de onde ela veio.
 *
 * Existe para as origens públicas raspadas (CETESB, SIAM/MG), que não emitem documento nenhum:
 * sem isto o comprovante é uma peça nossa que afirma um resultado sem dizer de onde ele saiu — e
 * o HTML, que já passou pela nossa mão, era descartado no fim da requisição.
 *
 * O que se guarda é PROCEDÊNCIA, não fé pública: URL exata, método, parâmetros enviados, código
 * HTTP, tamanho e SHA-256 dos bytes recebidos. Ninguém consegue provar com isso que o órgão
 * certifica o conteúdo — prova-se que este endereço, nesta hora, devolveu exatamente estes bytes,
 * e o hash amarra o arquivo à captura.
 *
 * 🔴 **Parâmetro de credencial nunca entra.** Estas duas origens não têm login, mas o coletor é
 * genérico e vai ser reusado: chave que cheire a senha/token sai como `[omitido]` antes de chegar
 * ao papel, que o cliente baixa.
 */
trait ColetaPaginasDaOrigem
{
    /** @var list<array<string, mixed>> */
    private array $paginasDaOrigem = [];

    /**
     * Zera o acumulado. Chamar no início de `consultar()` — o provider pode ser reaproveitado
     * entre consultas e página de um alvo no comprovante de outro é vazamento, não bug de UI.
     */
    private function zerarPaginas(): void
    {
        $this->paginasDaOrigem = [];
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  bool  $principal  a página MOSTRA o resultado? `false` é a tela de busca, o eco do que
     *                           foi perguntado — ela fica no documento (prova o que se pediu), mas
     *                           nunca na frente: comprovante que abre num formulário vazio parece
     *                           não ter achado nada.
     */
    private function coletarPagina(
        string $titulo,
        string $metodo,
        string $url,
        array $params,
        ?Response $resposta,
        bool $principal = true,
    ): void {
        // 🔴 Dois tetos, e é de propósito. O de ARQUIVO limita o que pesa (o HTML guardado, que
        // conta na cota do cliente); o de PROCEDÊNCIA limita só linhas de texto. Enquanto era um
        // teto só, a CETESB (1 busca + até 12 fichas = 13 páginas) passava do limite de 8 e as
        // páginas 9 a 13 SUMIAM em silêncio: as unidades continuavam impressas na tabela do
        // comprovante, mas sem endereço, sem hash e fora da `assinaturaDaOrigem()` — o documento
        // afirmava linhas cuja seção "de onde o dado veio" não cobria. Passar do teto de arquivo
        // hoje é o mesmo caso da página gigante logo abaixo: a procedência continua verdadeira e
        // só o `html` fica de fora.
        $tetoArquivo = max(0, (int) config('consultas.comprovantes.paginas_origem.max_paginas', 8));
        $tetoProcedencia = max($tetoArquivo, (int) config('consultas.comprovantes.paginas_origem.max_procedencia', 64));

        if ($resposta === null || count($this->paginasDaOrigem) >= $tetoProcedencia) {
            return;
        }

        $arquivadas = 0;
        foreach ($this->paginasDaOrigem as $pagina) {
            $arquivadas += ($pagina['html'] ?? null) === null ? 0 : 1;
        }

        $corpo = $resposta->body();
        $limiteBytes = max(0, (int) config('consultas.comprovantes.paginas_origem.max_bytes_pagina', 2_000_000));

        $this->paginasDaOrigem[] = [
            'titulo' => $titulo,
            'principal' => $principal,
            'url' => $url,
            'metodo' => strtoupper($metodo),
            'params' => $this->paramsPublicaveis($params),
            'http' => $resposta->status(),
            'bytes' => strlen($corpo),
            'sha256' => hash('sha256', $corpo),
            // Página gigante — ou além do teto de arquivo — entra na procedência (URL, hash e
            // tamanho continuam verdadeiros) mas não no arquivo: o hash é dos bytes RECEBIDOS, e é
            // isso que o papel declara.
            'html' => (strlen($corpo) <= $limiteBytes && $arquivadas < $tetoArquivo) ? $corpo : null,
        ];
    }

    /**
     * As páginas de RESULTADO primeiro, a tela de busca por último — a ordem em que a evidência é
     * lida, não a ordem em que ela foi baixada. Estável dentro de cada grupo.
     *
     * @return list<array<string, mixed>>
     */
    private function paginasColetadas(): array
    {
        $principais = array_values(array_filter($this->paginasDaOrigem, fn (array $p) => $p['principal'] ?? true));
        $eco = array_values(array_filter($this->paginasDaOrigem, fn (array $p) => ! ($p['principal'] ?? true)));

        return array_merge($principais, $eco);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    private function paramsPublicaveis(array $params): array
    {
        $publicaveis = [];

        foreach ($params as $chave => $valor) {
            if (is_array($valor) || is_object($valor)) {
                continue;
            }

            $publicaveis[(string) $chave] = preg_match('/senha|password|token|secret|login|pkcs12/i', (string) $chave) === 1
                ? '[omitido]'
                : (string) $valor;
        }

        return $publicaveis;
    }
}
