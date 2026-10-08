<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * O imóvel foi NOTIFICADO por descumprir a função social da propriedade (PEUC)?
 *
 * É a pergunta mais grave que a família GeoSampa responde, e a planilha de due diligence do cliente
 * **não a faz** — foi achada varrendo as 477 camadas do WFS em 2026-09-09. Custo de provedor R$ 0.
 *
 * 🔴 **Por que importa mais que quase tudo no Anexo I:** notificado por PEUC (Parcelamento,
 * Edificação ou Utilização Compulsórios, art. 182 da Constituição e Estatuto da Cidade) o
 * proprietário tem prazo para dar uso ao imóvel. Não dando, entra **IPTU progressivo no tempo** —
 * a alíquota dobra a cada ano até 15% — e, esgotado o prazo, o Município pode **desapropriar
 * pagando em títulos da dívida pública**, resgatáveis em até 10 anos. A obrigação é *propter rem*:
 * acompanha o imóvel e cai no colo de quem compra.
 *
 * 🔴 **`in_iptu_progressivo` é o campo que muda a negociação**, e por isso ele vira linha própria
 * no resumo: notificado com progressivo já ligado é dinheiro saindo todo ano, não risco futuro.
 *
 * 🔴 **Casa por ATRIBUTO, e a coluna guarda 10 caracteres, não 11.** `cd_sql_imovel_notificado`
 * grava `setor+quadra+lote` **sem o dígito** (`'0010210028'`). Mandar os 11 dígitos que o usuário
 * digita devolve zero feições — e zero, nesta família, é lido como "não incide". Seria afirmar que
 * um imóvel notificado está limpo. Provado com controle positivo em 2026-09-09 (1 feição).
 *
 * ⚠️ A geometria da camada é PONTO (`ge_ponto`), então o casamento espacial seria pior que o de
 * atributo: ponto não intersecta o polígono do lote de forma confiável. Aqui o atributo não é só
 * mais barato — é o único exato.
 *
 * 🔴 **Dado, nunca certidão** e **fonte sem veredito** — regras da família
 * (`docs/provedores/prefeitura-sp/geosampa.md` §5). Estar notificado é fato do IMÓVEL, e o cadastro municipal
 * não tem fé pública: quem precisa do documento continua precisando pedi-lo à Prefeitura.
 *
 * ⚠️ **Cobertura: município de São Paulo.** Imóvel de outra cidade não tem SQL e a fonte fica
 * INDISPONÍVEL — nunca devolve zero, que aqui seria um "nada consta" falso.
 */
class GeoSampaImovelNotificadoFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'geosampa_imovel_notificado';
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
        return 'geosampa/imovel-notificado';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /** SQL do imóvel: 11 dígitos, sem máscara — a mesma normalização das irmãs. */
    public function params(array $alvo): array
    {
        $sql = preg_replace('/\D/', '', (string) ($alvo['sql'] ?? '')) ?? '';

        return strlen($sql) === 11 ? ['sql' => $sql] : [];
    }

    /** O documento do alvo diz QUEM consulta; o imóvel entra pelo SQL. PF e PJ pela mesma porta. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * ⚠️ Coluna nova aqui exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica` —
     * chave sem rótulo é descartada em silêncio, e o campo pago fica invisível.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'tipologia' => 'Tipologia',
            'situacao' => 'Situação',
            'iptu_progressivo' => 'IPTU progressivo',
            'area_atuacao' => 'Área de atuação',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_imovel_notificado', 1.00);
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
        return 'A consulta de imóvel notificado por função social cobre apenas o município de São '
            .'Paulo e é feita pelo SQL do imóvel (o Código de Contribuinte do IPTU, 11 dígitos). '
            .'Informe o SQL para consultar este imóvel.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);

            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'SUCESSO',
                'incide' => true,
                'total_registros' => (int) ($raw['total_incidencias'] ?? count($registros)),
                'total_incidencias' => (int) ($raw['total_incidencias'] ?? count($registros)),
                'registros' => $registros,
                'precisao' => $raw['precisao'] ?? 'exata',
                'mensagem' => $this->resumo($registros),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'NAO_ENCONTRADO',
                'incide' => false,
                'total_registros' => 0,
                'total_incidencias' => 0,
                'registros' => [],
                // Descreve o que a BASE diz, e não regularidade. Sem "certidão", sem "negativa": o
                // cadastro municipal não tem fé pública e quem precisa do papel continua precisando.
                'mensagem' => 'O imóvel não consta no cadastro municipal de imóveis notificados por '
                    .'descumprimento da função social da propriedade (PEUC), segundo a base '
                    .'cartográfica do Município de São Paulo. A consulta é do dado municipal e não '
                    .'substitui certidão emitida pela Prefeitura.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        // retry/fatal/erro_participante ficam na trilha `_fontes_erro` do job.
        return [];
    }

    /**
     * O imóvel de que a consulta fala — sem isto o comprovante seria uma tabela sem dono.
     *
     * @return array<string, mixed>
     */
    private function identificacao(array $raw): array
    {
        return array_filter([
            'sql' => $raw['sql'] ?? null,
            'sql_formatado' => $raw['sql_formatado'] ?? null,
            'logradouro' => $raw['logradouro'] ?? null,
            'numero' => $raw['numero'] ?? null,
            'area_terreno' => $raw['area_terreno'] ?? null,
            'area_construida' => $raw['area_construida'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Uma linha por notificação. Tabela PLANA: o presenter lê `registros[]` e rotula coluna a
     * coluna — payload aninhado cairia no `blocoCertidao` e a relação inteira seria descartada.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['incidencias'] ?? []) as $n) {
            if (! is_array($n)) {
                continue;
            }

            $linhas[] = array_filter([
                'tipologia' => $this->texto($n['dc_tipologia'] ?? null),
                'situacao' => $this->texto($n['dc_situacao_imovel_notificado'] ?? null),
                'iptu_progressivo' => $this->texto($n['in_iptu_progressivo'] ?? null),
                'area_atuacao' => $this->texto($n['tx_area_atuacao'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /**
     * @param  list<array<string, string>>  $registros
     */
    private function resumo(array $registros): string
    {
        $total = count($registros);
        $plural = $total === 1 ? 'notificação' : 'notificações';

        // 🔴 O progressivo ganha frase própria: notificado COM progressivo ligado é dinheiro saindo
        // todo ano, não risco futuro — e é o que decide o preço na mesa de negociação.
        $comProgressivo = 0;
        foreach ($registros as $r) {
            if (str_starts_with(mb_strtolower($r['iptu_progressivo'] ?? ''), 's')) {
                $comProgressivo++;
            }
        }

        $texto = "O imóvel consta com {$total} {$plural} por descumprimento da função social da "
            .'propriedade (PEUC), segundo a base cartográfica do Município de São Paulo.';

        if ($comProgressivo > 0) {
            $texto .= ' ⚠️ IPTU progressivo no tempo JÁ APLICADO: a alíquota sobe a cada ano até o '
                .'teto legal, e persistindo o descumprimento o Município pode desapropriar pagando '
                .'em títulos da dívida pública.';
        } else {
            $texto .= ' A notificação abre prazo para dar uso ao imóvel; descumprido, entra IPTU '
                .'progressivo no tempo e, depois, desapropriação com pagamento em títulos.';
        }

        return $texto.' A obrigação acompanha o imóvel. A consulta é do dado municipal e não '
            .'substitui certidão emitida pela Prefeitura.';
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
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
