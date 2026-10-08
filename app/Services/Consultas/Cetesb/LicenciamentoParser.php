<?php

namespace App\Services\Consultas\Cetesb;

/**
 * Parser das DUAS telas do "Consulte o andamento de seu processo" da CETESB
 * (`licenciamento.cetesb.sp.gov.br/cetesb/processo_consulta.asp`).
 *
 * Contrato medido em 2026-08-23, R$ 0 — ver `docs/provedores/cetesb/cetesb.md`. É ASP legado dos anos
 * 2000: tabela sobre tabela, `<font>` aninhado e nenhuma classe semântica. Por isso o parser NÃO
 * navega por seletor de posição (`table[3] > tr[2] > td[1]`), que quebraria na primeira mudança de
 * layout, e sim por ÂNCORA de conteúdo:
 *
 * - **Nível 1** lê a querystring dos `<a href="processo_resultado2.asp?...">`. Tudo o que a linha
 *   mostra (razão social, município, logradouro) e tudo o que o drill precisa (`nmuncp`, `nseqnc`)
 *   já vem nos params — não é preciso raspar as células.
 * - **Nível 2** casa `<b>RÓTULO</b> - VALOR` para o cadastro, e para a tabela de solicitações
 *   aceita qualquer `<tr>` de 7 células cuja 2ª seja uma data `dd/mm/aaaa`.
 *
 * 🔴 **A página não declara charset e os bytes são ISO-8859-1.** Pior: a querystring vem MISTA —
 * `razao` chega percent-encoded sobre latin1 (`%C7%D5ES`) e `muni` chega com o acento cru
 * (`muni=SÃO PAULO`, sem escapar). Converter o documento para UTF-8 ANTES de parsear quebraria o
 * primeiro caso. Por isso todo o parse roda sobre os BYTES ORIGINAIS e a conversão latin1→UTF-8 é
 * a última coisa que acontece com cada valor, depois do `rawurldecode` — assim as duas grafias
 * caem no mesmo caminho.
 */
class LicenciamentoParser
{
    /** Texto que a origem devolve quando o documento não tem nenhuma unidade cadastrada. */
    public const SEM_OCORRENCIA = 'Nenhuma Ocorr';

    /**
     * Nível 1: a relação de unidades do documento consultado.
     *
     * @param  string  $html  bytes crus da resposta (ISO-8859-1), sem conversão prévia
     * @return list<array{razao_social: string, municipio: string, logradouro: string, municipio_codigo: string, sequencia: string, documento: string}>
     */
    public function unidades(string $html): array
    {
        // 🔴 `\s` NÃO pode entrar na classe negada: a CETESB deixa o acento de `muni` CRU e sem
        // escapar (`muni=SÃO PAULO`), espaço inclusive. Cortar no primeiro branco perdia `nmuncp`
        // e `nseqnc` de toda unidade cuja cidade tem nome composto — medido: 7 de 11 sumiam.
        preg_match_all('/processo_resultado2\.asp\?([^"\'>\n]+)/i', $html, $m);

        $unidades = [];
        $vistos = [];

        foreach ($m[1] as $query) {
            // `&amp;` aparece na fonte porque é HTML; sem desfazer, o primeiro param engoliria o resto.
            parse_str(str_replace('&amp;', '&', html_entity_decode($query, ENT_QUOTES, 'ISO-8859-1')), $params);

            $codigo = $this->digitos($params['nmuncp'] ?? '');
            $sequencia = $this->digitos($params['nseqnc'] ?? '');

            // Sem o par (município, sequência) o drill é impossível — a linha não serve para nada.
            if ($codigo === '' || $sequencia === '') {
                continue;
            }

            // O mesmo anchor aparece duas vezes por unidade: uma vivo e outra dentro de um
            // comentário HTML que a CETESB deixou no fonte. Sem dedup, toda unidade viraria duas.
            $chave = $codigo.'-'.$sequencia;
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;

            $unidades[] = [
                'razao_social' => $this->param($params['razao'] ?? ''),
                'municipio' => $this->param($params['muni'] ?? ''),
                'logradouro' => $this->param($params['logrd'] ?? ''),
                'municipio_codigo' => $codigo,
                'sequencia' => $sequencia,
                'documento' => $this->digitos($params['cgc'] ?? ''),
            ];
        }

        return $unidades;
    }

    /**
     * A consulta encontrou zero unidades? É diferente de "a página falhou": a CETESB responde
     * `200` com a frase, e essa é a NEGATIVA legítima que o normalizador precisa distinguir de erro.
     */
    public function semOcorrencia(string $html): bool
    {
        return $this->unidades($html) === []
            && str_contains(html_entity_decode(strip_tags($html), ENT_QUOTES, 'ISO-8859-1'), self::SEM_OCORRENCIA);
    }

    /**
     * Nível 2: cadastro da unidade + as solicitações dela.
     *
     * @param  string  $html  bytes crus da resposta (ISO-8859-1)
     * @return array{cadastro: array<string, string>, solicitacoes: list<array<string, string>>}
     */
    public function unidade(string $html): array
    {
        // Aqui — ao contrário do nível 1 — NÃO há querystring: todo valor é texto de célula. Então
        // vale converter o documento inteiro de uma vez, e os rótulos deste arquivo (que são UTF-8,
        // como todo fonte PHP daqui) passam a casar com os da página.
        $html = $this->limpar(html_entity_decode($html, ENT_QUOTES, 'ISO-8859-1'));

        return [
            'cadastro' => array_filter([
                'razao_social' => $this->rotulo($html, 'Razão Social'),
                'logradouro' => $this->rotulo($html, 'Logradouro'),
                'numero' => $this->rotulo($html, 'Nº'),
                'complemento' => $this->rotulo($html, 'Complemento'),
                'bairro' => $this->rotulo($html, 'Bairro'),
                'cep' => $this->rotulo($html, 'CEP'),
                'municipio' => $this->rotulo($html, 'Município'),
                'documento' => $this->rotulo($html, 'CNPJ'),
                'cadastro_cetesb' => $this->rotulo($html, 'Nº do Cadastro na CETESB'),
                'atividade' => $this->rotulo($html, 'Descrição da Atividade'),
            ], fn ($v) => $v !== null && $v !== ''),
            'solicitacoes' => $this->solicitacoes($html),
        ];
    }

    /**
     * As 7 colunas da tabela de solicitações, na ordem em que a CETESB as publica.
     *
     * @return list<array<string, string>>
     */
    private function solicitacoes(string $html): array
    {
        // Cada `<tr>` isolado primeiro: casar as 7 células de uma vez num único regex sobre o
        // documento inteiro faria o `.*?` atravessar a fronteira das linhas em tabela irregular.
        preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $linhas);

        $colunas = ['sd', 'sd_data', 'processo', 'objeto', 'documento', 'situacao', 'desde'];
        $saida = [];

        foreach ($linhas[1] as $linha) {
            preg_match_all('/<td\b[^>]*>(.*?)<\/td>/is', $linha, $celulas);

            $valores = array_map(fn ($c) => $this->texto($c), $celulas[1]);
            if (count($valores) !== 7) {
                continue;
            }

            // A âncora que separa dado de cabeçalho e de espaçador: a 2ª coluna é a data da SD.
            if (! preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $valores[1])) {
                continue;
            }

            $saida[] = array_combine($colunas, $valores);
        }

        return $saida;
    }

    /** Valor de `<b>RÓTULO</b> - VALOR`; a CETESB às vezes põe o hífen DENTRO do `<b>`. */
    private function rotulo(string $html, string $rotulo): ?string
    {
        // O rótulo quebra linha no meio no HTML da origem ("Razão\n Social", "Nº\n do Cadastro"),
        // então cada espaço do procurado vira "qualquer espaço" — inclusive entidade e tag.
        // 🔴 `<[^>]*>` cru casaria também `</td>` e `<td>`, e como o quantificador é guloso ele
        // atravessava a fronteira da célula: com "Descrição da Atividade" VAZIA o separador comia
        // até a tabela seguinte e o valor saía "SD Nº", o cabeçalho da lista de solicitações
        // (medido em prod). O `(?!\/?td\b)` prende o casamento dentro da própria célula.
        $procurado = implode('(?:\s|<(?!\/?td\b)[^>]*>)+', array_map(
            fn ($p) => preg_quote($p, '/'),
            preg_split('/\s+/', $rotulo) ?: [],
        ));

        // O hífen separador é consumido AQUI, fora do grupo. Deixá-lo opcional colado ao `(.*?)`
        // lazy não funciona: o lazy casa vazio e o `- ` sobrava na frente do valor (medido).
        // O corte é pelo fim da célula — recortar em `-` quebraria CEP e endereço com hífen.
        // Entre o `</b>` e o hífen a origem fecha um `</font>` — por isso o separador aceita TAG,
        // não só espaço. Sem isso o `- ` sobrava colado na frente de 7 dos 10 valores (medido).
        if (! preg_match('/<b>\s*'.$procurado.'\s*-?\s*<\/b>(?:\s|<(?!\/?td\b)[^>]*>)*-?\s*(.*?)<\/td>/isu', $html, $m)) {
            return null;
        }

        return $this->texto($m[1]) ?: null;
    }

    /** Tags fora, entidades resolvidas, espaço colapsado — e só então latin1 → UTF-8. */
    private function texto(string $bruto): string
    {
        return $this->limpar(html_entity_decode(strip_tags($bruto), ENT_QUOTES, 'ISO-8859-1'));
    }

    /**
     * Valor vindo da QUERYSTRING do anchor. Só aqui entra o `rawurldecode` — aplicá-lo ao texto
     * comum corromperia endereço que contenha `%` literal, e `parse_str` já desfez os `+`.
     */
    private function param(string $bruto): string
    {
        return $this->limpar($bruto);
    }

    private function limpar(string $texto): string
    {
        // `\xA0` é o nbsp em latin1 — `trim()` sozinho não o remove e ele sobra na ponta do valor.
        $texto = trim(preg_replace('/[\s\xA0]+/', ' ', $texto) ?? '');

        // 🔴 O teste é "já é UTF-8 válido?", NÃO "tem byte alto?". `unidade()` converte o documento
        // inteiro de uma vez e depois recorta célula a célula — com o teste por byte alto a segunda
        // passada convertia de novo e `TELECOMUNICAÇÕES` virava `TELECOMUNICAÃÃES`. Texto latin1
        // acentuado reprova em `mb_check_encoding` (`Ç`+`Õ` = 0xC7 0xD5, e 0xD5 não é continuação),
        // então a checagem separa os dois casos e a função fica idempotente.
        return mb_check_encoding($texto, 'UTF-8')
            ? $texto
            : mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
    }

    private function digitos(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
    }
}
