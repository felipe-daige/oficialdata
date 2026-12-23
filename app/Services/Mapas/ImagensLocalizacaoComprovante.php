<?php

namespace App\Services\Mapas;

use App\Support\Mapas\EnderecoTexto;
use App\Support\Mapas\PreviaLocalizacao;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Satélite e fachada de um endereço, em `data:` URI, para entrar no PDF do comprovante.
 *
 * 🔴 **Por que baixar em vez de linkar.** A prévia do canvas devolve URL ASSINADA do Google, e o
 * navegador do usuário a busca. No PDF isso não funciona por dois motivos independentes: o dompdf
 * não sai para a rede ao renderizar (a imagem sairia quebrada), e a URL carrega a assinatura da
 * NOSSA chave — um PDF anexado a um processo é peça que circula, e distribuir a assinatura junto
 * seria entregar a chave para quem receber o arquivo. Baixar aqui e embutir os bytes resolve os
 * dois: o documento fica autocontido e não leva credencial nenhuma dentro.
 *
 * 🔴 **O valor disto é anterior à prova, e é o que justifica o custo.** A imagem não comprova
 * residência — o endereço veio de base agregada privada, sem método declarado. O que ela faz é
 * FILTRAR DILIGÊNCIA: satélite de terreno baldio diz que o endereço envelheceu antes de o
 * escritório pagar um oficial de justiça para ir até lá, e a fachada diz se é casa, prédio ou
 * galpão — o que muda quem pode receber a citação. A legenda do comprovante afirma exatamente
 * isso no relatório de lote em `reports/consulta-lote/_localizacoes`. Comprovantes comerciais omitem fotos.
 *
 * ⚠️ **Nunca derruba o comprovante.** Toda falha — teto de gasto batido, endereço que não
 * geocodifica, Google fora do ar, timeout — devolve `null` e o PDF sai sem a seção. Comprovante sem
 * mapa é um comprovante; consulta paga sem documento nenhum é o defeito que estamos consertando.
 *
 * Custo por endereço: satélite US$ 0,002 + fachada US$ 0,007 (franquia de 10 mil/mês em cada), sob
 * o mesmo teto de `ConsumoMapasService` que freia o canvas. A contagem é feita lá dentro, pelo
 * `PreviaLocalizacao` — não registrar de novo aqui é o que impede o gasto de sair dobrado.
 */
class ImagensLocalizacaoComprovante
{
    /** Teto de bytes por imagem embutida. Acima disso a imagem sai do PDF em vez de inchá-lo. */
    private const MAX_BYTES = 1_500_000;

    public function __construct(private readonly PreviaLocalizacao $previa) {}

    /** Todos os endereços distintos; ausência de imagem fica explícita no PDF. */
    public function paraEnderecos(array $enderecos): array
    {
        $saida = [];
        foreach ($enderecos as $endereco) {
            if (! is_array($endereco) && ! is_string($endereco)) {
                continue;
            }
            $rotulo = is_string($endereco) ? trim($endereco) : EnderecoTexto::formatar($endereco);
            if ($rotulo === '') {
                continue;
            }
            $chave = EnderecoTexto::canonico($endereco) ?? mb_strtoupper($rotulo);
            if (isset($saida[$chave])) {
                continue;
            }
            $saida[$chave] = $this->para($endereco) ?? [
                'endereco' => $rotulo,
                'imagens' => [],
                'aviso' => 'Imagem indisponível para este endereço nesta emissão. O endereço informado pela fonte foi preservado.',
            ];
        }

        return array_values($saida);
    }

    /**
     * Uma seção de localização, pronta para a blade, ou `null` quando não há o que mostrar.
     *
     * @param  array<string,mixed>|string  $endereco  partes estruturadas ou a linha de endereço
     * @return array{endereco:string, imagens:list<array{titulo:string, dados:string, capturada_em:?string}>}|null
     */
    public function para(array|string $endereco): ?array
    {
        // A ficha investigativa devolve endereço como LINHA de texto; o `/telefone` devolve campos
        // separados. `EnderecoTexto::partes()` é o tradutor que o canvas já usa — sem ele, metade
        // das fontes ficaria sem mapa por diferença de formato, não por falta de endereço.
        $partes = is_string($endereco) ? EnderecoTexto::partes($endereco) : $endereco;

        if (! is_array($partes) || $partes === []) {
            return null;
        }

        try {
            // `resolverPorToken` exige o token em cache (fluxo do canvas). Aqui o endereço está em
            // mãos, então vale o caminho direto — e é ele que registra o consumo e respeita o teto.
            $dados = $this->previa->paraEndereco($partes);
        } catch (Throwable $e) {
            Log::warning('comprovante: prévia de localização falhou', ['erro' => $e->getMessage()]);

            return null;
        }

        if ($dados === null) {
            return null;
        }

        $imagens = [];

        if ($satelite = $this->baixar($dados['satelite']['preview'] ?? null)) {
            $imagens[] = [
                'titulo' => 'Vista de satélite',
                'dados' => $satelite,
                'capturada_em' => null,
            ];
        }

        // ⚠️ A data da fachada é OBRIGATÓRIA na legenda quando existe. Foto de rua sem data é lida
        // como "é assim hoje", e o acervo do Street View tem trechos de anos atrás — a diferença
        // entre um imóvel reformado e o mesmo imóvel em obra decide se o oficial reconhece o local.
        if ($fachada = $this->baixar($dados['fachada']['preview'] ?? null)) {
            $imagens[] = [
                'titulo' => 'Fachada (vista da via pública)',
                'dados' => $fachada,
                'capturada_em' => $dados['fachada']['capturada_em_rotulo'] ?? null,
            ];
        }

        if ($imagens === []) {
            return null;
        }

        return [
            'endereco' => is_string($endereco) ? $endereco : EnderecoTexto::formatar($partes),
            'imagens' => $imagens,
        ];
    }

    /**
     * Os bytes da imagem como `data:` URI.
     *
     * O `Content-Type` vem da resposta, não do palpite: o Static Maps devolve PNG e o Street View
     * JPEG, e errar o tipo no `data:` faz o dompdf desenhar um retângulo vazio sem reclamar.
     */
    private function baixar(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        try {
            $resposta = Http::timeout(12)->get($url);

            if (! $resposta->successful()) {
                return null;
            }

            $bytes = $resposta->body();
            $tipo = strtok((string) $resposta->header('Content-Type'), ';') ?: 'image/png';

            // Resposta de ERRO do Google vem 200 com corpo minúsculo (o "Sorry, we have no imagery
            // here" é uma imagem cinza de poucos KB) — e um retângulo cinza dentro de um comprovante
            // sugere que se olhou o endereço e não havia nada lá. Sem imagem é mais honesto.
            if (! str_starts_with($tipo, 'image/') || strlen($bytes) < 2000 || strlen($bytes) > self::MAX_BYTES) {
                return null;
            }

            return 'data:'.$tipo.';base64,'.base64_encode($bytes);
        } catch (Throwable $e) {
            Log::warning('comprovante: falha ao baixar imagem de localização', ['erro' => $e->getMessage()]);

            return null;
        }
    }
}
