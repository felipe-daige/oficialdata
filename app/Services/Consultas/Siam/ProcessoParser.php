<?php

namespace App\Services\Consultas\Siam;

/**
 * Parser das duas telas do SIAM/MG (`siam.mg.gov.br/siam/processo/`).
 *
 * Contrato medido em 2026-08-24, R$ 0 — ver `docs/provedores/semad-mg/siam-mg.md`. É JSP legado do
 * Oracle Portal: tabela `class="OraTable"`, células sem semântica e **resposta em ISO-8859-1 sem
 * declarar charset**. Vale aqui a disciplina do antigo parser HTML da CETESB (removido em 24/11/2026): o parse roda
 * sobre os BYTES ORIGINAIS e a conversão latin1 → UTF-8 é a ÚLTIMA coisa que acontece com cada
 * valor, porque a querystring dos links vem MISTA — `nome_empreendedor=VALE S.A` chega com espaço
 * cru e `nom_municipio=BARÃO DE COCAIS` chega com o acento cru, sem escapar.
 *
 * Duas âncoras de conteúdo, nunca posição:
 * - **Empreendedores** (etapa 1): a querystring dos `<a href="processo_emprto_emprdor.jsp?...">`
 *   já traz documento, nome, município e o `cod_empreendedor` que abre a etapa 2 — raspar célula
 *   seria trabalho a mais e mais frágil.
 * - **Processos** (etapa 2): `<tr>` de 4 células cuja primeira é um processo técnico `NNNNN/AAAA`.
 *
 * 🔴 **`Total de Registros: N` é o único juiz de "achou nada".** Zero resultado devolve `200`
 * limpo, com a tabela montada e a frase `Nenhum registro selecionado`. Ler status HTTP daria
 * sucesso vazio; ler a ausência de linhas confundiria página que MUDOU com base que não tem nada —
 * e inventar "nada consta" numa fonte ambiental é o erro do `certidao_tcu` com o sinal invertido.
 */
class ProcessoParser
{
    /**
     * Etapa 1: os empreendedores que casaram com o documento pesquisado.
     *
     * @param  string  $html  bytes crus da resposta (ISO-8859-1), sem conversão prévia
     * @return list<array{documento: string, nome: string, municipio: string, cod_empreendedor: string}>
     */
    public function empreendedores(string $html): array
    {
        // `\s` NÃO pode entrar na classe negada: `nome_empreendedor=VALE S.A` e
        // `nom_municipio=NOVA LIMA` vêm com o espaço CRU dentro do href. Cortar no primeiro branco
        // perderia o `nom_municipio` de toda cidade de nome composto — e é o mesmo erro que já
        // custou 7 de 11 unidades no parser da CETESB.
        preg_match_all('/processo_emprto_emprdor\.jsp\?([^"\'>\n]+)/i', $html, $m);

        $saida = [];
        $vistos = [];

        foreach ($m[1] as $query) {
            parse_str(str_replace('&amp;', '&', html_entity_decode($query, ENT_QUOTES, 'ISO-8859-1')), $params);

            $codigo = $this->digitos($params['cod_empreendedor'] ?? '');

            // Sem `cod_empreendedor` não há etapa 2 — a linha não serve para nada. É também o que
            // descarta o link de navegação da própria página, que não leva código nenhum.
            if ($codigo === '' || isset($vistos[$codigo])) {
                continue;
            }
            $vistos[$codigo] = true;

            $saida[] = [
                'documento' => $this->digitos($params['cpf_cnpj_emprdor'] ?? ''),
                'nome' => $this->texto($params['nome_empreendedor'] ?? ''),
                'municipio' => $this->texto($params['nom_municipio'] ?? ''),
                'cod_empreendedor' => $codigo,
            ];
        }

        return $saida;
    }

    /**
     * Etapa 2: a relação de processos técnicos (as 4 colunas que o SIAM publica).
     *
     * @param  string  $html  bytes crus da resposta (ISO-8859-1)
     * @return list<array{processo: string, empreendedor: string, empreendimento: string, total_processos: string, cod_empreendimento: string}>
     */
    public function processos(string $html): array
    {
        preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $linhas);

        $saida = [];

        foreach ($linhas[1] as $linha) {
            preg_match_all('/<td\b[^>]*>(.*?)<\/td>/is', $linha, $celulas);

            if (count($celulas[1]) !== 4) {
                continue;
            }

            $valores = array_map(fn ($c) => $this->limpar(html_entity_decode(strip_tags($c), ENT_QUOTES, 'ISO-8859-1')), $celulas[1]);

            // A âncora que separa dado de cabeçalho e de espaçador: a 1ª coluna é o processo
            // técnico, sempre `número/ano`. O cabeçalho ("Processo Tecnico") reprova aqui.
            if (! preg_match('#^\d+/\d{4}$#', $valores[0])) {
                continue;
            }

            // O drill de 3º nível é `javascript:escolheEmprto(692037)`. Guardamos o código porque
            // ele é a chave do detalhe (órgão, tipo de regularização, autos de infração) que hoje
            // NÃO é aberto — ver a nota "Nível 3" em docs/provedores/semad-mg/siam-mg.md.
            preg_match('/escolheEmprto\(\s*(\d+)/i', $linha, $cod);

            $saida[] = [
                'processo' => $valores[0],
                'empreendedor' => $valores[1],
                'empreendimento' => $valores[2],
                'total_processos' => $valores[3],
                'cod_empreendimento' => $cod[1] ?? '',
            ];
        }

        return $saida;
    }

    /**
     * `Total de Registros: N` — a contagem que a própria origem declara.
     *
     * `null` = a frase não está na página, ou seja o layout NÃO foi reconhecido. Quem chama trata
     * isso como indisponibilidade, nunca como zero: são coisas diferentes e só uma delas é notícia.
     */
    public function totalRegistros(string $html): ?int
    {
        // 🔴 Roda sobre os BYTES CRUS, sem `strip_tags` e sem o modificador `u`. Duas razões, as
        // duas medidas na página real:
        //   1. o JSP carrega JavaScript com `for (var i=0; i<x; i++)` — `strip_tags` lê o `<x;`
        //      como abertura de tag e engole o resto do documento até o próximo `>`, levando junto
        //      a contagem (a busca da VALE voltava "não reconhecida" com a página inteira na mão);
        //   2. os bytes são ISO-8859-1: `preg_match` com `/u` sobre UTF-8 inválido devolve `false`
        //      em silêncio, o que daria o mesmo falso negativo por outro caminho.
        // A frase vive num nó de texto só (`<span class="UptInputHeader"> Total de Registros: 44`),
        // então casar direto no HTML é seguro.
        return preg_match('/Total\s+de\s+Registros\s*:\s*(\d+)/i', $html, $m)
            ? (int) $m[1]
            : null;
    }

    /** Valor vindo da querystring do anchor (`parse_str` já desfez os `+`). */
    private function texto(string $bruto): string
    {
        return $this->limpar($bruto);
    }

    private function limpar(string $texto): string
    {
        // `\xA0` é o nbsp em latin1 (`&nbsp;` decodificado) — `trim()` sozinho não o remove.
        $texto = trim(preg_replace('/[\s\xA0]+/', ' ', $texto) ?? '');

        // O teste é "já é UTF-8 válido?", não "tem byte alto?": esta função roda sobre valores que
        // podem ter passado por uma conversão anterior, e converter duas vezes transforma
        // `BARÃO` em `BARÃO`. Assim ela fica idempotente.
        return mb_check_encoding($texto, 'UTF-8')
            ? $texto
            : mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
    }

    private function digitos(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
    }
}
