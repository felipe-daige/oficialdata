<?php

namespace App\Services\Consultas\Trf4;

/**
 * Lê as páginas da Consulta Processual Unificada do TRF4 (`consulta.trf4.jus.br`).
 *
 * Não é o HTML do eproc: o eproc da 4ª Região não busca por parte, e quem busca é este portal
 * clássico, que cobre os processos eletrônicos (eproc V2) e os antigos. Medido em 2026-10-01 —
 * docs/provedores/trf4-consulta/README.md.
 *
 * Saída no shape `data[0].processos[]` da família (e-SAJ/eproc), para a persistência e o
 * `TribunalRouter` funcionarem sem mudança.
 */
class Trf4Parser
{
    /** A recusa que a origem esconde num `<textarea>` invisível ("CPF/CNPJ não cadastrado…"). */
    public function validacao(string $html): ?string
    {
        if (! preg_match('/id="txaInfraValidacao"[^>]*>(.*?)<\/textarea>/si', $html, $m)) {
            return null;
        }

        $texto = $this->texto($m[1]);

        return $texto !== '' ? $texto : null;
    }

    /**
     * A recusa é RESPOSTA sobre o dado ("não cadastrado"), não falha nossa?
     *
     * Só estas frases viram "nada consta". Qualquer outra validação (captcha, forma inválida) é
     * `retry` — HTML desconhecido nunca vira ausência.
     */
    public function semCadastro(string $mensagem): bool
    {
        return (bool) preg_match('/n[ãa]o cadastrad[oa]|nenhum processo (?:encontrado|localizado)|n[ãa]o (?:foi|foram) encontrad/iu', $mensagem);
    }

    /** O formulário com captcha voltou no lugar do resultado. */
    public function pedeCaptcha(string $html): bool
    {
        return str_contains($html, 'cf-turnstile') && str_contains($html, 'frmValidaPesquisa');
    }

    /** Página de resultado de busca por parte ("Processos encontrados (CPF …)"), mesmo sem linha CNJ. */
    public function ehRelacao(string $html): bool
    {
        return (bool) preg_match('/Processos\s+encontrados(?:\s|<[^>]+>)*\(/iu', $html);
    }

    /** Linhas da relação com numeração ANTIGA (pré-CNJ), que o acervo não guarda. */
    public function linhasLegado(string $html): int
    {
        preg_match_all('/<a href="controlador\.php\?acao=consulta_processual_resultado_pesquisa[^"]*selForma=NU[^"]*">(.*?)<\/a>/si', $html, $m);

        return count(array_filter(
            $m[1],
            fn (string $linha) => ! preg_match('/\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}/', $linha),
        ));
    }

    public function ehFicha(string $html): bool
    {
        return (bool) preg_match('/<strong>Data de autua[çc][ãa]o:\s*<\/strong>/iu', $html);
    }

    /**
     * Os campos ocultos do `frmValidaPesquisa` — o POST do captcha precisa devolvê-los todos.
     *
     * @return array<string, string>
     */
    public function camposDoFormulario(string $html): array
    {
        if (! preg_match('/<form id="frmValidaPesquisa".*?<\/form>/si', $html, $form)) {
            return [];
        }

        preg_match_all('/<input type="hidden"[^>]*name="([^"]+)"[^>]*value="([^"]*)"/i', $form[0], $m, PREG_SET_ORDER);

        $campos = [];
        foreach ($m as $campo) {
            $campos[$campo[1]] = html_entity_decode($campo[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $campos;
    }

    public function sitekey(string $html): ?string
    {
        return preg_match('/class="cf-turnstile"[^>]*data-sitekey="([^"]+)"/i', $html, $m) ? $m[1] : null;
    }

    /**
     * A relação: agrupada por cidade (`<strong style="color:#FF6600;">`) e vara (`<strong>`), uma
     * linha por processo `N. CLASSE - NÚMERO (Processo Eletrônico - E-Proc V2 - RS)`.
     *
     * Só entra número CNJ de 20 dígitos: a relação mistura a numeração antiga do TRF4
     * (`2010.71.50.019858-3`), que o acervo não sabe guardar nem consultar de novo.
     *
     * @return list<array<string, mixed>>
     */
    public function relacao(string $html): array
    {
        $itens = [];
        $cidade = null;
        $vara = null;

        $padrao = '/<strong style="color:#FF6600;">(?<cidade>.*?)<\/strong>'
            .'|<strong>(?<vara>[^<]*)<\/strong>\s*<br\s*\/?>\s*(?:&nbsp;)*\s*(?=<a href="controlador\.php\?acao=consulta_processual_resultado_pesquisa)'
            .'|<a href="(?<href>controlador\.php\?acao=consulta_processual_resultado_pesquisa[^"]*selForma=NU[^"]*)">(?<linha>.*?)<\/a>/si';

        preg_match_all($padrao, $html, $m, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($m as $casou) {
            if (($casou['cidade'] ?? null) !== null) {
                $cidade = $this->texto($casou['cidade']);

                continue;
            }

            if (($casou['vara'] ?? null) !== null) {
                $vara = $this->texto($casou['vara']);

                continue;
            }

            $linha = $this->texto((string) $casou['linha']);

            if (! preg_match('/^\d+\.\s*(?<classe>.+?)\s+-\s+(?<numero>\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})\s*(?:\((?<sistema>[^)]*)\))?$/u', $linha, $l)) {
                continue;
            }

            $itens[] = array_filter([
                'processo' => $l['numero'],
                'classe' => trim($l['classe']),
                'vara' => $vara,
                'comarca' => $cidade,
                'sistema_origem' => trim((string) ($l['sistema'] ?? '')),
                'ficha_url' => html_entity_decode((string) $casou['href'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $itens;
    }

    /**
     * A ficha de um processo: capa, partes (com advogados) e a página de eventos exibida.
     *
     * @return array<string, mixed>
     */
    public function ficha(string $html): array
    {
        $registro = [];

        if (preg_match('/<strong>(?<classe>[^<]+?)\s+N[ºo°]\s+(?<numero>\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})\s*(?:\((?<sistema>[^)]*)\))?\s*<\/strong>/u', $html, $c)) {
            $registro['processo'] = $c['numero'];
            $registro['classe'] = $this->texto($c['classe']);
            if (($c['sistema'] ?? '') !== '') {
                $registro['sistema_origem'] = $this->texto($c['sistema']);
            }
        }

        $capa = [
            'distribuicao' => 'Data de autuação',
            'juiz' => 'Juiz',
            'vara' => 'Órgão Julgador',
            'situacao' => 'Situação',
            'competencia' => 'Competência',
        ];
        foreach ($capa as $nosso => $rotulo) {
            if (($valor = $this->campo($html, $rotulo)) !== null) {
                $registro[$nosso] = $valor;
            }
        }

        if (isset($registro['distribuicao'])) {
            $registro['distribuicao'] = preg_replace('/^(\d{2}\/\d{2}\/\d{4})\s+(\d{2}:\d{2}):\d{2}$/', '$1 às $2', $registro['distribuicao']);
        }

        // "2132.61" — ponto decimal, sem milhar. A família grava "R$ 2.132,61".
        if (($valor = $this->campo($html, 'Valor da causa')) !== null && is_numeric($valor)) {
            $numero = (float) $valor;
            $registro['valor_acao'] = 'R$ '.number_format($numero, 2, ',', '.');
            $registro['normalizado_valor_acao'] = $numero;
        }

        $registro += $this->assuntos($html);

        $partes = $this->partes($html);
        $registro += $partes;
        $registro['partes_rotulos'] = array_keys($partes);

        $registro['ultimas_movimentacoes'] = $this->eventos($html);

        $numeros = array_filter(array_column($registro['ultimas_movimentacoes'], 'evento'));
        if ($numeros !== []) {
            $registro['eventos_janela'] = [
                'maior' => max($numeros),
                'menor' => min($numeros),
                'visiveis' => count($numeros),
                'total' => max($numeros),
            ];
        }

        return array_filter($registro, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * Os eventos da página: `SEQ · DATA · MOVIMENTO`, do mais novo para o mais antigo.
     *
     * ⚠️ A tabela não fecha `</td>` nem `</tr>` na coluna de documentos — casar `<tr>…</tr>` perde
     * linhas. O padrão lê as três primeiras células de cada `<tr>` direto.
     *
     * @return list<array{data: string, movimento: string, evento: int}>
     */
    public function eventos(string $html): array
    {
        preg_match_all(
            '/<tr[^>]*>\s*<td>(\d+)<\/td>\s*<td[^>]*>\s*(\d{2}\/\d{2}\/\d{4})[^<]*<\/td>\s*<td>(.*?)<\/td>/si',
            $html,
            $m,
            PREG_SET_ORDER,
        );

        $eventos = [];
        foreach ($m as $linha) {
            $movimento = $this->texto($linha[3]);

            if ($movimento !== '') {
                $eventos[] = ['data' => $linha[2], 'movimento' => $movimento, 'evento' => (int) $linha[1]];
            }
        }

        return $eventos;
    }

    /** Endereço da próxima página de eventos, quando a origem oferece. */
    public function proximaPaginaDeEventos(string $html): ?string
    {
        return preg_match('/<a href="(controlador\.php\?acao=consulta_processual_resultado_pesquisa[^"]*numPagina=\d+)"[^>]*title="Clique aqui para mostrar os pr[óo]ximos eventos"/iu', $html, $m)
            ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : null;
    }

    /** "<strong>Juiz: </strong>FULANO<br />" */
    private function campo(string $html, string $rotulo): ?string
    {
        if (! preg_match('/<strong>\s*'.preg_quote($rotulo, '/').':\s*<\/strong>\s*([^<]*)</iu', $html, $m)) {
            return null;
        }

        $valor = $this->texto($m[1]);

        return $valor !== '' ? $valor : null;
    }

    /** @return array{assunto?: string, assuntos?: list<string>} */
    private function assuntos(string $html): array
    {
        if (! preg_match('/Assuntos<\/a>:\s*<\/strong>(.*?)<hr/si', $html, $bloco)) {
            return [];
        }

        preg_match_all('/\d+\.\s*([^<]+)/u', $bloco[1], $m);
        $assuntos = array_values(array_filter(array_map(fn ($a) => $this->texto($a), $m[1])));

        return $assuntos === [] ? [] : ['assunto' => $assuntos[0], 'assuntos' => $assuntos];
    }

    /**
     * Os polos (`EXEQUENTE: <strong>NOME</strong>`) e os advogados (`Nome: X (Advogado do EXEQUENTE)`),
     * na convenção da família: `NOME Advogado: FULANO`, polo nomeado pela classe.
     *
     * @return array<string, string>
     */
    private function partes(string $html): array
    {
        $partes = [];

        preg_match_all('/(?:&nbsp;)+\s*([A-ZÀ-Ú][A-ZÀ-Ú \/]+?):\s*<strong>(.*?)<\/strong>/u', $html, $polos, PREG_SET_ORDER);
        foreach ($polos as $p) {
            $chave = $this->chaveDoRotulo($p[1]);
            $nome = $this->texto($p[2]);

            if ($chave === '' || $nome === '') {
                continue;
            }

            $partes[$chave] = isset($partes[$chave]) ? $partes[$chave].' | '.$nome : $nome;
        }

        preg_match_all('/<strong>Nome:\s*<\/strong>([^<(]+)\(Advogado do ([^)]+)\)/u', $html, $advs, PREG_SET_ORDER);
        foreach ($advs as $a) {
            $chave = $this->chaveDoRotulo($a[2]);

            if (isset($partes[$chave])) {
                $partes[$chave] .= ' Advogado: '.$this->texto($a[1]);
            }
        }

        return $partes;
    }

    private function chaveDoRotulo(string $rotulo): string
    {
        $limpo = rtrim(trim($rotulo), ':');
        $semAcento = @iconv('UTF-8', 'ASCII//TRANSLIT', $limpo);

        return strtolower(preg_replace('/[^a-zA-Z]/', '', $semAcento === false ? $limpo : $semAcento) ?? '');
    }

    private function texto(string $html): string
    {
        $semTag = preg_replace('/<[^>]+>/', ' ', $html) ?? '';
        $decodificado = html_entity_decode($semTag, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decodificado = str_replace("\u{00A0}", ' ', $decodificado);

        return trim(preg_replace('/\s+/u', ' ', $decodificado) ?? '');
    }
}
