<?php

namespace App\Services\Rfb;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Acesso à origem dos Dados Abertos do CNPJ: lista competências, lista arquivos e baixa.
 *
 * A origem é um share Nextcloud público (ver `config/rfb.origem`). Duas consequências práticas:
 *
 * 1. **Listar é PROPFIND, não GET.** Não existe índice em HTML para raspar; o que existe é WebDAV.
 * 2. **O `Range:` funciona.** É o que permite baixar um arquivo em N conexões — e é a diferença
 *    entre 4 minutos e 21 minutos para os 686 MB de `Socios*.zip` (medido em 2026-08-18).
 *
 * Spec: docs/produtos/busca-de-bens/estado-atual.md §11.4
 */
class RepositorioDumpRfb
{
    /** @return list<string> competências AAAA-MM, da mais antiga para a mais nova */
    public function competencias(): array
    {
        $meses = [];

        foreach ($this->propfind('') as $href => $_) {
            if (preg_match('#/(\d{4}-\d{2})/?$#', $href, $m)) {
                $meses[] = $m[1];
            }
        }

        sort($meses);

        return $meses;
    }

    public function ultimaCompetencia(): string
    {
        $meses = $this->competencias();

        if ($meses === []) {
            throw new RuntimeException('A origem da RFB não listou nenhuma competência.');
        }

        return end($meses);
    }

    /**
     * Arquivos de uma competência, com o tamanho declarado.
     *
     * O tamanho não é enfeite: é ele que fecha o download por faixas (precisa saber onde termina)
     * e é ele que o importador confere no fim, porque `.zip` truncado só falha lá na frente, com
     * mensagem de zip corrompido que não diz que o problema foi a rede.
     *
     * @return array<string,int> nome do arquivo => bytes
     */
    public function arquivos(string $competencia): array
    {
        $saida = [];

        foreach ($this->propfind($competencia.'/') as $href => $bytes) {
            $nome = rawurldecode(basename(rtrim($href, '/')));

            if ($bytes !== null && $nome !== '' && $nome !== $competencia) {
                $saida[$nome] = $bytes;
            }
        }

        return $saida;
    }

    /**
     * Baixa um arquivo em N conexões paralelas, cada uma com sua faixa de bytes.
     *
     * Escreve direto em disco (uma parte por conexão) e concatena — nada disso passa por memória:
     * `Estabelecimentos0.zip` tem 2,2 GB e não caberia.
     */
    public function baixar(string $competencia, string $arquivo, string $destino, ?int $bytesEsperados = null): int
    {
        $conexoes = max(1, (int) config('rfb.download.conexoes', 6));
        $tentativas = max(1, (int) config('rfb.download.tentativas', 3));
        $url = $this->url($competencia.'/'.$arquivo);
        $total = $bytesEsperados ?? ($this->arquivos($competencia)[$arquivo] ?? null);

        if ($total === null) {
            throw new RuntimeException("A origem não tem `{$arquivo}` na competência {$competencia}.");
        }

        // Arquivo pequeno em 6 conexões é overhead puro; e o cálculo de faixa com pedaço menor que
        // o número de conexões produziria faixas vazias.
        if ($total < 8 * 1024 * 1024) {
            $conexoes = 1;
        }

        $pedaco = (int) ceil($total / $conexoes);
        $partes = [];

        for ($i = 0; $i < $conexoes; $i++) {
            $inicio = $i * $pedaco;
            $fim = min($inicio + $pedaco - 1, $total - 1);

            if ($inicio > $fim) {
                break;
            }

            $partes[] = ['inicio' => $inicio, 'fim' => $fim, 'caminho' => $destino.'.part'.$i];
        }

        // Partes de uma carga anterior que morreu no meio não são reaproveitadas: o arquivo da
        // origem pode ter mudado. Dentro DESTA chamada, sim — é a retomada.
        $this->limpar($partes);
        $this->ultimosErros = [];

        for ($tentativa = 1; $tentativa <= $tentativas; $tentativa++) {
            $faltando = array_values(array_filter(
                $partes,
                fn (array $p) => ! is_file($p['caminho']) || filesize($p['caminho']) !== ($p['fim'] - $p['inicio'] + 1),
            ));

            if ($faltando === []) {
                break;
            }

            $this->baixarFaixas($url, $faltando);
        }

        $faltando = array_values(array_filter(
            $partes,
            fn (array $p) => ! is_file($p['caminho']) || filesize($p['caminho']) !== ($p['fim'] - $p['inicio'] + 1),
        ));

        if ($faltando !== []) {
            $this->limpar($partes);

            // O motivo vai junto: "falhou em 6 faixa(s)" sozinho escondeu por dez dias que a origem
            // estava ESTRANGULANDO as conexões (206 a ~20 KB/s), não recusando.
            throw new RuntimeException(
                "Download de `{$arquivo}` falhou em ".count($faltando)." faixa(s) após {$tentativas} tentativas"
                .($this->ultimosErros !== [] ? ' — '.implode('; ', array_unique($this->ultimosErros)) : '').'.',
            );
        }

        $this->concatenar($partes, $destino);
        $this->limpar($partes);

        $baixado = (int) filesize($destino);

        if ($baixado !== $total) {
            @unlink($destino);

            throw new RuntimeException("`{$arquivo}` veio com {$baixado} bytes; a origem declarou {$total}.");
        }

        return $baixado;
    }

    /** @var list<string> motivo de cada faixa que não terminou, na última rodada */
    private array $ultimosErros = [];

    /**
     * Baixa (ou RETOMA) cada faixa. Parte que já tem bytes continua de onde parou — a origem
     * estrangula e derruba conexão, e apagar o que veio fazia cada tentativa recomeçar do zero.
     *
     * Sem tempo limite TOTAL: download lento mas andando não é falha. O que aborta é ficar abaixo
     * de `velocidade_minima` por `janela_lenta` segundos — conexão morta de fato.
     *
     * @param  list<array{inicio:int,fim:int,caminho:string}>  $faixas
     */
    private function baixarFaixas(string $url, array $faixas): void
    {
        $multi = curl_multi_init();
        $handles = [];
        $this->ultimosErros = [];

        foreach ($faixas as $faixa) {
            $esperado = $faixa['fim'] - $faixa['inicio'] + 1;
            $jaTem = is_file($faixa['caminho']) ? (int) filesize($faixa['caminho']) : 0;

            if ($jaTem > $esperado) {
                @unlink($faixa['caminho']);
                $jaTem = 0;
            }

            if ($jaTem === $esperado) {
                continue;
            }

            $fh = fopen($faixa['caminho'], 'ab');
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FILE => $fh,
                CURLOPT_RANGE => ($faixa['inicio'] + $jaTem).'-'.$faixa['fim'],
                CURLOPT_USERPWD => config('rfb.origem.token').':',
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 30,
                CURLOPT_LOW_SPEED_LIMIT => (int) config('rfb.download.velocidade_minima', 10240),
                CURLOPT_LOW_SPEED_TIME => (int) config('rfb.download.janela_lenta', 120),
                CURLOPT_FAILONERROR => true,
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[] = [$ch, $fh];
        }

        do {
            $status = curl_multi_exec($multi, $ativos);
            if ($ativos) {
                curl_multi_select($multi, 1.0);
            }
        } while ($ativos && $status === CURLM_OK);

        $resultado = [];
        while ($info = curl_multi_info_read($multi)) {
            $resultado[spl_object_id($info['handle'])] = $info['result'];
        }

        foreach ($handles as [$ch, $fh]) {
            $codigo = $resultado[spl_object_id($ch)] ?? CURLE_OK;

            if ($codigo !== CURLE_OK) {
                $this->ultimosErros[] = sprintf(
                    'HTTP %d, curl %d (%s)',
                    curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
                    $codigo,
                    curl_strerror($codigo),
                );
            }

            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
            fclose($fh);
        }

        curl_multi_close($multi);
    }

    /** @param list<array{caminho:string}> $partes */
    private function concatenar(array $partes, string $destino): void
    {
        $saida = fopen($destino, 'wb');

        foreach ($partes as $parte) {
            $entrada = fopen($parte['caminho'], 'rb');
            stream_copy_to_stream($entrada, $saida);
            fclose($entrada);
        }

        fclose($saida);
    }

    /** @param list<array{caminho:string}> $partes */
    private function limpar(array $partes): void
    {
        foreach ($partes as $parte) {
            @unlink($parte['caminho']);
        }
    }

    /**
     * PROPFIND de profundidade 1.
     *
     * @return array<string,?int> href => bytes (null quando é diretório)
     */
    private function propfind(string $caminho): array
    {
        $resposta = Http::withBasicAuth((string) config('rfb.origem.token'), '')
            ->withHeaders(['Depth' => '1'])
            ->timeout(120)
            ->send('PROPFIND', $this->url($caminho));

        if (! $resposta->successful() && $resposta->status() !== 207) {
            throw new RuntimeException("A origem da RFB respondeu {$resposta->status()} ao listar `{$caminho}`.");
        }

        $xml = @simplexml_load_string($resposta->body());

        if ($xml === false) {
            throw new RuntimeException('A origem da RFB devolveu um XML que não parseia.');
        }

        $xml->registerXPathNamespace('d', 'DAV:');
        $saida = [];

        foreach ($xml->xpath('//d:response') ?: [] as $no) {
            $no->registerXPathNamespace('d', 'DAV:');
            $href = (string) ($no->xpath('d:href')[0] ?? '');
            $tamanho = $no->xpath('.//d:getcontentlength')[0] ?? null;

            if ($href !== '') {
                $saida[$href] = $tamanho === null ? null : (int) (string) $tamanho;
            }
        }

        return $saida;
    }

    private function url(string $caminho): string
    {
        return rtrim((string) config('rfb.origem.base_url'), '/').'/'.ltrim($caminho, '/');
    }
}
