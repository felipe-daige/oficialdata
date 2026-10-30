<?php

namespace App\Services\Consultas\Cartorio;

/**
 * Cobertura do ONR/RI Digital medida na cascata pública, para a VITRINE e o /app/status dizerem
 * antes do pagamento em que municípios o documento sai.
 *
 * Por que é snapshot e não consulta ao vivo: a lista só existe como dropdown do portal, e montá-la
 * inteira custa 2 requisições por UF por serviço — 108 raspagens para desenhar um painel. O
 * caminho OPERACIONAL (autocomplete, gate de preço, cotação) continua indo ao portal por
 * `CotacaoRiDigital::municipios()`, com cache de uma semana; este arquivo é só o que a vitrine
 * mostra.
 *
 * 🔴 Snapshot apodrece em silêncio — é o mesmo risco do mapa da CND Municipal, que já perdeu 7
 * municípios sem avisar. Por isso o `medido_em` é EXIBIDO no painel: cobertura sem data é
 * promessa sem lastro. Remedir = `php artisan onr:medir-cobertura`.
 *
 * A medição de 2026-08-14 achou o que a doc do provedor não diz: as duas coberturas são
 * DIFERENTES, e a da certidão contém a da visualização (257 municípios a mais, em 17 UFs).
 */
class CoberturaOnr
{
    /** Chave curta (a que aparece no config e no painel) → valor do dropdown `ddlServicos`. */
    public const SERVICOS = [
        'matricula' => CotacaoRiDigital::SERVICO_VISUALIZACAO,
        'certidao' => CotacaoRiDigital::SERVICO_CERTIDAO,
    ];

    /** Fonte da vitrine → serviço medido. */
    public const FONTE_SERVICO = [
        'registradores_matricula' => 'matricula',
        'registradores_certidao' => 'certidao',
    ];

    public static function arquivo(): string
    {
        return __DIR__.'/dados/cobertura-onr.php';
    }

    /**
     * O snapshot como está no disco. Arquivo ausente devolve estrutura vazia em vez de estourar:
     * a vitrine perde o painel, não a venda.
     *
     * @return array{medido_em: string, servicos: array<string, array<string, list<string>>>}
     */
    public static function dados(): array
    {
        static $cache = null;

        if ($cache === null) {
            $cache = is_file(static::arquivo()) ? (array) require static::arquivo() : [];
        }

        return [
            'medido_em' => (string) ($cache['medido_em'] ?? ''),
            'servicos' => (array) ($cache['servicos'] ?? []),
        ];
    }

    /**
     * Municípios por UF de um serviço, prontos para exibir: o portal desce a nível de
     * CIRCUNSCRIÇÃO em 5 UFs ("NITERÓI - 14º REGISTRO DE IMÓVEIS DA 5ª CIRCUNSCRIÇÃO", 8 linhas
     * só em Niterói), e contar linha como município inflaria o Rio de 92 para 108. O que o
     * usuário procura é o nome do município; a serventia ele escolhe depois, no formulário.
     *
     * @return array<string, list<string>>
     */
    public static function municipiosPorUf(string $servico): array
    {
        // Memo por serviço: a vitrine e o status chamam isto seis vezes por render (resumo duas
        // vezes na página, duas no painel, mais as duas listas), e cada passada normaliza ~3.370
        // entradas e ordena duas vezes. O snapshot é imutável dentro da requisição.
        static $memo = [];

        if (isset($memo[$servico])) {
            return $memo[$servico];
        }

        $bruto = (array) (static::dados()['servicos'][$servico] ?? []);
        $saida = [];

        foreach ($bruto as $uf => $entradas) {
            $nomes = [];
            foreach ((array) $entradas as $entrada) {
                $nome = trim(explode(' - ', (string) $entrada)[0]);
                if ($nome !== '') {
                    $nomes[$nome] = true;
                }
            }

            ksort($nomes);
            $saida[(string) $uf] = array_keys($nomes);
        }

        ksort($saida);

        return $memo[$servico] = $saida;
    }

    /**
     * Números do cabeçalho do painel e do chip. `so_certidao` é o achado que justifica o painel
     * ter DOIS serviços em vez de um: municípios que emitem inteiro teor sem oferecer
     * visualização da matrícula.
     *
     * @return array{medido_em: string, matricula: array{ufs: int, municipios: int},
     *               certidao: array{ufs: int, municipios: int}, so_certidao: int, ufs_divergentes: int}
     */
    public static function resumo(): array
    {
        $matricula = static::municipiosPorUf('matricula');
        $certidao = static::municipiosPorUf('certidao');

        $soCertidao = 0;
        $divergentes = 0;

        foreach ($certidao as $uf => $municipios) {
            $extras = array_diff($municipios, $matricula[$uf] ?? []);
            $soCertidao += count($extras);
            $divergentes += $extras === [] ? 0 : 1;
        }

        return [
            'medido_em' => static::dados()['medido_em'],
            'matricula' => ['ufs' => count($matricula), 'municipios' => array_sum(array_map('count', $matricula))],
            'certidao' => ['ufs' => count($certidao), 'municipios' => array_sum(array_map('count', $certidao))],
            'so_certidao' => $soCertidao,
            'ufs_divergentes' => $divergentes,
        ];
    }

    /**
     * Snapshot NOMINAL dos cartórios (arquivo separado do de municípios de propósito: são ~3,5 mil
     * serventias, e quem só quer o painel de municípios não deve pagar por elas em memória).
     */
    public static function arquivoCartorios(): string
    {
        // Override por config: um teste que mede não pode ter como sobrescrever o snapshot medido da
        // árvore viva. Sem a chave, o caminho versionado de sempre.
        $sobrescrito = config('rpa.onr.arquivo_cartorios');

        return is_string($sobrescrito) && $sobrescrito !== ''
            ? $sobrescrito
            : __DIR__.'/dados/cartorios-onr.php';
    }

    /**
     * @return array{servico: string, ufs: array<string, array{medido_em: string, municipios: array<string, list<string>>}>}
     */
    public static function cartoriosDados(): array
    {
        static $cache = null;

        if ($cache === null) {
            $cache = is_file(static::arquivoCartorios()) ? (array) require static::arquivoCartorios() : [];
        }

        return [
            'servico' => (string) ($cache['servico'] ?? 'certidao'),
            'ufs' => (array) ($cache['ufs'] ?? []),
        ];
    }

    /**
     * Cartórios de uma UF, por município. Vazio quando a UF ainda não foi medida — a medição é por
     * UF e leva ~2 s por município, então o snapshot é parcial durante a varredura, e a tela tem de
     * saber a diferença entre "não medido" e "não tem".
     *
     * @return array<string, list<string>>
     */
    public static function cartoriosDaUf(string $uf): array
    {
        $uf = strtoupper(trim($uf));

        return (array) (static::cartoriosDados()['ufs'][$uf]['municipios'] ?? []);
    }

    /**
     * @return array{ufs: int, municipios: int, cartorios: int, medido_em: string, servico: string}
     */
    public static function resumoCartorios(): array
    {
        $dados = static::cartoriosDados();
        $municipios = 0;
        $cartorios = 0;
        $datas = [];

        foreach ($dados['ufs'] as $uf) {
            $porMunicipio = (array) ($uf['municipios'] ?? []);
            $municipios += count($porMunicipio);
            $cartorios += array_sum(array_map('count', $porMunicipio));

            $data = (string) ($uf['medido_em'] ?? '');
            if ($data !== '') {
                $datas[] = $data;
            }
        }

        // A data exibida é a MAIS ANTIGA das UFs medidas, nunca a mais nova: o painel promete o
        // conjunto, e o conjunto só é tão fresco quanto sua parte mais velha.
        sort($datas);

        return [
            'ufs' => count($dados['ufs']),
            'municipios' => $municipios,
            'cartorios' => $cartorios,
            'medido_em' => $datas[0] ?? '',
            'servico' => $dados['servico'],
        ];
    }

    /**
     * Municípios de uma UF que SÓ a certidão alcança — o painel marca esses, porque é onde a
     * escolha do documento muda a resposta.
     *
     * @return list<string>
     */
    public static function apenasCertidao(string $uf): array
    {
        return array_values(array_diff(
            static::municipiosPorUf('certidao')[$uf] ?? [],
            static::municipiosPorUf('matricula')[$uf] ?? [],
        ));
    }
}
