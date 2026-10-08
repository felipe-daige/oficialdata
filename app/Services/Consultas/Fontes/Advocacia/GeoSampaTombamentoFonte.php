<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Tombamento e patrimônio cultural sobre um imóvel do município de São Paulo — nas TRÊS esferas.
 *
 * Responde de uma vez as duas linhas que a planilha de due diligence separa (contrato medido em
 * 2026-09-08, custo de provedor R$ 0):
 *
 *  - **A35 — IPHAN (federal):** *"o Imóvel não é tombado isoladamente, tampouco integra conjunto
 *    tombado pelo IPHAN"*;
 *  - **A36 — CONPRESP e CONDEPHAAT:** *"não incide sobre o Imóvel legislação de preservação
 *    municipal e estadual do patrimônio cultural"*.
 *
 * 🔴 **São duas linhas na planilha e UMA fonte aqui de propósito.** A camada `bem_tombado` traz as
 * resoluções dos três órgãos na MESMA feição (`tx_resolucao_conpresp`/`_condephaat`/`_iphan`), então
 * dividir em duas fontes faria as duas repetirem a mesma consulta e rachar a resposta ao meio — o
 * comprador pagaria dois cards para ler uma linha cada. É a regra de fonte única do CLAUDE.md: mesmo
 * domínio lê da mesma fonte canônica. Quem separa é o RESULTADO, que rotula cada linha pelo órgão.
 *
 * 🔴 **"É tombado" e "é vizinho de tombado" não são a mesma resposta**, e o parecer inteiro depende
 * da diferença. `bem_tombado` diz que o imóvel É protegido (não se demole, não se descaracteriza);
 * área envoltória diz que ele é VIZINHO de um protegido — o que restringe altura, fachada e
 * publicidade, mas não impede obra. Somar as duas num número só trocaria uma restrição de fachada
 * por uma proibição de demolir.
 *
 * 🔴 **Isto NÃO é a certidão.** A Prefeitura publica as camadas como dado aberto e emite a
 * *Certidão de Incidência de Legislação Municipal e Estadual de Patrimônio Cultural* no balcão; só
 * ela tem fé pública. O texto afirma "consta / não consta na base cartográfica do Município" e diz
 * que não substitui a certidão. Ver a regra dura em `docs/provedores/prefeitura-sp/geosampa.md` §5.
 *
 * 🔴 **Fonte de DADO: sem veredito.** Imóvel tombado não é irregularidade do proprietário — é
 * atributo do bem, e frequentemente um atributo valioso. Pintá-lo de vermelho no dossiê acusaria de
 * pendência quem não tem nenhuma.
 *
 * ⚠️ **Cobertura: município de São Paulo.** A camada do CONDEPHAAT aqui é o recorte PAULISTANO do
 * tombamento estadual — imóvel de outra cidade do estado não está nela, e o portal do CONDEPHAAT
 * (que teria o estado inteiro) está atrás de Imperva. Não prometer cobertura estadual.
 */
class GeoSampaTombamentoFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    /**
     * A grafia EXATA com que a origem escreve a ausência.
     *
     * 🔴 `tx_resolucao_condephaat: 'não consta'` quer dizer NÃO tombado por aquele órgão. Tratar
     * campo não-vazio como "tem resolução" acusaria todo imóvel tombado por um órgão de estar
     * tombado pelos três — e o parecer diria que a demolição precisa de anuência estadual e federal
     * que ninguém pediu.
     */
    private const AUSENCIA = ['não consta', 'nao consta', 'não há', 'nao ha', '-', 'n/a'];

    /** Rótulo da camada do provider para o bem tombado que É o imóvel consultado. */
    private const CAMADA_BEM_TOMBADO = 'Bem tombado';

    /**
     * Rótulo do bem tombado que apenas ENCOSTA no lote.
     *
     * 🔴 Achado no smoke real de 2026-09-08, e é o falso positivo mais caro desta fonte: o lote
     * comum 001.001.0002 voltou "tombado" por causa das **LUMINÁRIAS ORNAMENTAIS DA LIGHT** —
     * 1.772 feições de poste ornamental tombado, com `cd_setor_fiscal` VAZIO, cuja geometria
     * intersecta calçada e lote de meia São Paulo. O parecer diria "o imóvel é tombado" quando o
     * tombado é o poste na frente dele.
     *
     * O discriminador está no próprio dado: a feição do bem tombado carrega o SQL DELE
     * (`cd_setor_fiscal` + `cd_quadra_fiscal` + `cd_lote`). Casou com o lote consultado, o tombado
     * é o imóvel; veio vazio ou diferente, é vizinhança — que continua aparecendo, porque é
     * informação útil, mas não vira veredito sobre o imóvel.
     */
    private const CAMADA_BEM_VIZINHO = 'Bem tombado nas proximidades';

    public function chave(): string
    {
        return 'geosampa_tombamento';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'geosampa';
    }

    public function slug(): string
    {
        return 'geosampa/tombamento';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        $sql = preg_replace('/\D/', '', (string) ($alvo['sql'] ?? '')) ?? '';

        return strlen($sql) === 11 ? ['sql' => $sql] : [];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * ⚠️ Coluna nova aqui exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica`:
     * chave sem rótulo é descartada em silêncio.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'tipo' => 'Proteção',
            'bem' => 'Bem',
            'endereco' => 'Endereço',
            'nivel' => 'Nível de tombamento',
            'zepec' => 'ZEPEC',
            'situacao' => 'Situação',
            'resolucao_conpresp' => 'Resolução CONPRESP (municipal)',
            'resolucao_condephaat' => 'Resolução CONDEPHAAT (estadual)',
            'resolucao_iphan' => 'Resolução IPHAN (federal)',
            'atualizado_em' => 'Atualizado em',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_tombamento', 1.00);
    }

    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        );
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->params($alvo) !== [];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta de tombamento cobre apenas o município de São Paulo e é feita pelo SQL do '
            .'imóvel (o Código de Contribuinte do IPTU, 11 dígitos). Informe o SQL para consultar '
            .'este imóvel.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);
            $tombado = $this->temBemTombado($registros);
            $envoltoria = $this->temEnvoltoria($registros);

            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'SUCESSO',
                'tombado' => $tombado,
                'em_area_envoltoria' => $envoltoria,
                'orgaos' => $this->orgaos($registros),
                'total_registros' => count($registros),
                'total_incidencias' => (int) ($raw['total_incidencias'] ?? count($registros)),
                'incidencias_omitidas' => (int) ($raw['incidencias_omitidas'] ?? 0),
                'registros' => $registros,
                'precisao' => $raw['precisao'] ?? 'exata',
                'mensagem' => $this->resumo($tombado, $envoltoria, $registros, (string) ($raw['precisao'] ?? 'exata')),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'NAO_ENCONTRADO',
                'tombado' => false,
                'em_area_envoltoria' => false,
                'orgaos' => [],
                'total_registros' => 0,
                'total_incidencias' => 0,
                'registros' => [],
                'mensagem' => 'O imóvel não consta como tombado nem em área envoltória de bem tombado '
                    .'(CONPRESP, CONDEPHAAT ou IPHAN), segundo a base cartográfica do Município de São '
                    .'Paulo. A consulta é do dado municipal e não substitui a Certidão de Incidência de '
                    .'Legislação de Patrimônio Cultural emitida pela Prefeitura.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /** @return array<string, mixed> */
    private function identificacao(array $raw): array
    {
        return array_filter([
            'sql' => $raw['sql'] ?? null,
            'sql_formatado' => $raw['sql_formatado'] ?? null,
            'logradouro' => $raw['logradouro'] ?? null,
            'numero' => $raw['numero'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Uma linha por proteção incidente, com o TIPO na frente — é ele que separa "o imóvel é
     * tombado" de "o imóvel é vizinho de um tombado".
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];
        $sqlConsultado = $this->sqlDoLote((string) ($raw['sql'] ?? ''));

        foreach ((array) ($raw['incidencias'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $linhas[] = array_filter([
                'tipo' => $this->tipoDaLinha($item, $sqlConsultado),
                'bem' => $this->texto($item['nm_area_tombada'] ?? $item['nm_area'] ?? $item['nm_imovel'] ?? null),
                'endereco' => $this->texto($item['nm_endereco'] ?? null),
                'nivel' => $this->texto($item['tx_nivel_tombamento'] ?? null),
                'zepec' => $this->texto($item['tx_zepec'] ?? null),
                'situacao' => $this->texto($item['tx_situacao_tombamento'] ?? null),
                'resolucao_conpresp' => $this->resolucao($item['tx_resolucao_conpresp'] ?? null),
                'resolucao_condephaat' => $this->resolucao($item['tx_resolucao_condephaat'] ?? null),
                'resolucao_iphan' => $this->resolucao($item['tx_resolucao_iphan'] ?? null),
                'atualizado_em' => $this->data($item['dt_carga'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /**
     * O que esta linha diz sobre o IMÓVEL: ele É o bem tombado, ou apenas tem um por perto?
     *
     * Só a camada `Bem tombado` precisa da distinção — as envoltórias já são, por definição,
     * "vizinhança de um bem protegido", e o rótulo delas já diz isso.
     *
     * @param  array<string, mixed>  $item
     */
    private function tipoDaLinha(array $item, string $sqlConsultado): ?string
    {
        $camada = $this->texto($item['_camada'] ?? null);

        if ($camada !== self::CAMADA_BEM_TOMBADO) {
            return $camada;
        }

        $sqlDoBem = $this->sqlDoLote(
            (string) ($item['cd_setor_fiscal'] ?? '')
            .(string) ($item['cd_quadra_fiscal'] ?? '')
            .(string) ($item['cd_lote'] ?? '')
        );

        // Sem SQL no registro (mobiliário urbano) ou SQL de outro lote: é vizinhança.
        return $sqlDoBem !== '' && $sqlDoBem === $sqlConsultado
            ? self::CAMADA_BEM_TOMBADO
            : self::CAMADA_BEM_VIZINHO;
    }

    /**
     * Os 10 dígitos que identificam o LOTE (setor + quadra + lote), sem o dígito verificador.
     *
     * O dígito fica de fora dos dois lados da comparação de propósito: `cd_digito_sql` vem `null`
     * na camada de lotes, então incluí-lo faria o casamento falhar sempre e todo bem tombado
     * viraria "vizinhança" — trocando um falso positivo por um falso negativo.
     */
    private function sqlDoLote(string $valor): string
    {
        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        return strlen($digitos) >= 10 ? substr($digitos, 0, 10) : '';
    }

    /**
     * Resolução do órgão, ou `null` quando a origem grafou a AUSÊNCIA como texto.
     *
     * 🔴 Este método é a defesa contra o falso positivo mais caro desta fonte — ver
     * {@see self::AUSENCIA}.
     */
    private function resolucao(mixed $valor): ?string
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        return in_array(mb_strtolower($texto), self::AUSENCIA, true) ? null : $texto;
    }

    /** @param  list<array<string, string>>  $registros */
    private function temBemTombado(array $registros): bool
    {
        foreach ($registros as $linha) {
            if (($linha['tipo'] ?? null) === self::CAMADA_BEM_TOMBADO) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<array<string, string>>  $registros */
    private function temEnvoltoria(array $registros): bool
    {
        foreach ($registros as $linha) {
            if (str_starts_with((string) ($linha['tipo'] ?? ''), 'Área envoltória')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Os órgãos que efetivamente protegem o imóvel — só os que têm resolução DE VERDADE.
     *
     * @param  list<array<string, string>>  $registros
     * @return list<string>
     */
    private function orgaos(array $registros): array
    {
        $orgaos = [];

        foreach ($registros as $linha) {
            // 🔴 A linha de VIZINHANÇA não credita órgão: a resolução dela protege o poste, não o
            // imóvel. Sem esta guarda, o resumo de um lote livre com uma luminária tombada na
            // calçada sairia "(CONPRESP)" — atribuindo ao imóvel uma proteção que é de outro bem.
            if (($linha['tipo'] ?? null) === self::CAMADA_BEM_VIZINHO) {
                continue;
            }

            foreach (['conpresp' => 'CONPRESP', 'condephaat' => 'CONDEPHAAT', 'iphan' => 'IPHAN'] as $campo => $sigla) {
                if (isset($linha['resolucao_'.$campo])) {
                    $orgaos[$sigla] = true;
                }
            }

            // A envoltória traz o órgão no próprio rótulo da camada, sem repetir a resolução.
            foreach (['CONPRESP', 'CONDEPHAAT', 'IPHAN'] as $sigla) {
                if (str_contains((string) ($linha['tipo'] ?? ''), $sigla)) {
                    $orgaos[$sigla] = true;
                }
            }
        }

        return array_keys($orgaos);
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** `2026-08-09Z` (a grafia do GeoServer) → `09/08/2026`. */
    private function data(mixed $valor): ?string
    {
        $bruto = $this->texto($valor);

        if ($bruto === null) {
            return null;
        }

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $bruto, $m) === 1
            ? "{$m[3]}/{$m[2]}/{$m[1]}"
            : $bruto;
    }

    /** @param  list<array<string, string>>  $registros */
    private function resumo(bool $tombado, bool $envoltoria, array $registros, string $precisao): string
    {
        $partes = [];

        // Nem tombado, nem em envoltória — mas a consulta ACHOU coisa (bem tombado vizinho, tipo as
        // luminárias da Light). O texto tem de negar sobre o IMÓVEL e ainda assim mostrar o achado,
        // porque um bem tombado colado costuma virar área envoltória na revisão seguinte.
        if (! $tombado && ! $envoltoria) {
            $vizinhos = count(array_filter(
                $registros,
                fn (array $l) => ($l['tipo'] ?? null) === self::CAMADA_BEM_VIZINHO,
            ));

            $frase = 'O imóvel não consta como tombado nem em área envoltória, segundo a base '
                .'cartográfica do Município de São Paulo.';

            if ($vizinhos > 0) {
                $frase .= ' ⚠️ Há '.$vizinhos.' bem(ns) tombado(s) cuja área encosta no lote sem '
                    .'estar cadastrado nele (mobiliário urbano ou imóvel vizinho) — informativo, '
                    .'não é tombamento deste imóvel.';
            }

            return $frase.' Não substitui a Certidão de Incidência de Legislação de Patrimônio '
                .'Cultural emitida pela Prefeitura.';
        }

        if ($tombado) {
            $partes[] = 'O imóvel CONSTA como bem tombado';
        }

        if ($envoltoria) {
            $partes[] = $tombado
                ? 'e está em área envoltória de bem tombado'
                : 'O imóvel está em ÁREA ENVOLTÓRIA de bem tombado — é vizinho de um bem protegido, '
                    .'o que costuma restringir altura, fachada e publicidade, mas não equivale a ser tombado';
        }

        $orgaos = $this->orgaos($registros);
        $frase = implode(' ', $partes).($orgaos !== [] ? ' ('.implode(', ', $orgaos).')' : '').'.';

        // 🔴 Verificação por envoltória do LOTE (lote grande demais para o filtro exato): só se pode
        // dizer "pode incidir". Ver `GeoSampaProvider::WKT_MAX_BYTES`.
        if ($precisao === 'aproximada') {
            return $frase.' ⚠️ Verificação APROXIMADA: o lote é grande demais para o filtro exato, '
                .'então foi usada a área envoltória do lote — confirme na Certidão de Incidência de '
                .'Legislação de Patrimônio Cultural da Prefeitura.';
        }

        return $frase.' Consulta à base cartográfica do Município de São Paulo; não substitui a '
            .'Certidão de Incidência de Legislação de Patrimônio Cultural emitida pela Prefeitura.';
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
