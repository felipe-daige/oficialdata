<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use App\Support\DataBr;

/**
 * SIVISA-SP — licença sanitária ESTADUAL de São Paulo
 * (`sivisa.saude.sp.gov.br/.../cidadaoLicenca.consultaEstabelecimento.logic`).
 *
 * Complementa a `anvisa_empresa` por baixo: a AFE federal atinge poucas empresas (fabricante,
 * distribuidor, importador de produto regulado), enquanto a licença sanitária estadual/municipal
 * atinge QUALQUER estabelecimento que manipule alimento, medicamento, cosmético ou preste serviço de
 * saúde — restaurante, mercado, farmácia, clínica, salão. Na prática é a licença que mais aparece
 * numa diligência de estabelecimento comercial.
 *
 * Contrato do painel InfoSimples, colado em 2026-07-30 — nenhuma chamada externa:
 * - params: `cnpj` **ou** `cpf` (o alvo), **mais `municipio` OBRIGATÓRIO** (é o único param marcado
 *   com `*` além do token — a origem tem um seletor de município, não uma busca estadual);
 * - `200` em `data[0]`: `razao_social`, `nome_fantasia`, `cnpj` + `normalizado_cnpj`,
 *   `licenca_sanitaria`, `atividade_economica`, `situacao` (ex.: `"DEFERIDO"`), `data_vencimento`,
 *   `endereco`, `observacoes`, `site_receipt`;
 * - `611` e `612` são **billable**. Preço R$ 0,20.
 *
 * ⚠️ **A grafia do `municipio` é a incógnita paga desta fonte.** O exemplo do painel ECOA
 * `"SAO PAULO / SP"`, mas o eco do painel já se provou formatado e não literal: no
 * `pm_sp_licenca_bombeiros` o mesmo eco aparecia com " / SP" e o smoke passou com o município puro.
 * Como `611`/`612` cobram, o formato é **env** (`ADVOCACIA_SIVISA_FORMATO_MUNICIPIO`:
 * `simples` | `com_uf`) e não código — o primeiro smoke decide sem deploy.
 *
 * Fonte de **DADO**: licença vencida ou ausente não é veredito de irregularidade daqui. A exigência
 * depende da atividade exercida, que está no CNAE e não no nosso alcance; o que entregamos é a
 * `situacao` e o vencimento, com a leitura ficando com o usuário.
 */
class SivisaSpFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'sivisa_sp';
    }

    public function slug(): string
    {
        return 'sivisa/sp';
    }

    /** A origem publica `cnpj` E `cpf`: profissional autônomo de saúde licencia no próprio CPF. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sivisa_sp', 1.00);
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function params(array $alvo): array
    {
        return parent::params($alvo) + ['municipio' => $this->municipio($alvo)];
    }

    /**
     * Município como a origem espera. `simples` manda "SAO PAULO"; `com_uf` manda "SAO PAULO / SP",
     * a grafia que o painel ecoa (com espaço nos dois lados da barra — copiar sem os espaços seria
     * inventar uma terceira grafia).
     */
    private function municipio(array $alvo): string
    {
        $municipio = trim((string) ($alvo['municipio'] ?? ''));
        if ($municipio === '') {
            return '';
        }

        if (config('advocacia.sivisa.formato_municipio', 'simples') !== 'com_uf') {
            return $municipio;
        }

        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        return $uf === '' ? $municipio : "{$municipio} / {$uf}";
    }

    /**
     * Sem município não chama: o param é obrigatório na origem e `611`/`612` cobram. O município sai
     * da consulta cadastral GRÁTIS do mesmo lote (mesmo mecanismo do AVCB).
     *
     * A licença é ESTADUAL de São Paulo, então alvo fora de SP não tem o que consultar — chamar
     * gastaria dinheiro para receber "nenhum registro".
     */
    public function aplicavelPara(array $alvo): bool
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        return $this->municipio($alvo) !== '' && ($uf === '' || $uf === 'SP');
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf !== '' && $uf !== 'SP') {
            return 'O SIVISA é a vigilância sanitária do estado de São Paulo — o alvo está em '
                .$uf.'. A licença sanitária de outro estado não é consultada aqui.';
        }

        return 'A licença sanitária é consultada por MUNICÍPIO. O município vem da consulta '
            .'cadastral — inclua o cadastro no mesmo lote, ou complete o município na ficha do alvo.';
    }

    /**
     * Situações da origem que significam licença EM VIGOR — as únicas que viram registro em
     * `certidoes`.
     *
     * ⚠️ Whitelist, não blocklist, e por isso curta: o contrato da InfoSimples
     * (`docs/provedores/infosimples/README.md`, linha do `sivisa/sp`) documenta **um** valor
     * observado, `"DEFERIDO"`, e o enum completo da origem nunca foi enumerado. Chutar os outros
     * seria inventar contrato; deixar passar o que não se conhece geraria alerta de renovação em
     * licença cancelada. A regra do projeto já decidiu esse empate: nenhum alerta é melhor que
     * alerta errado. Valor novo observado num smoke ENTRA aqui, com a evidência no `smokes.md`.
     *
     * @var list<string>
     */
    private const SITUACOES_VIGENTES = ['DEFERIDO'];

    /**
     * Licença sanitária é documento com PRAZO — entra em `certidoes` e nos alertas de vencimento.
     *
     * É a única das 24 fontes que não registravam certidão a trazer data de vencimento da origem
     * (AVCB, AFE da ANVISA e CCIR devolvem `situacao`, não prazo). Licença vencida fecha
     * estabelecimento; ficar de fora do aviso era o buraco mais caro do conjunto.
     */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    /**
     * Traduz o bloco de DADO para o vocabulário do `CertidaoRegistro`.
     *
     * Existe para o bloco NÃO precisar de um `status` no topo: `status` ali faz o presenter pintar
     * badge de veredito, e esta fonte reproduz a `situacao` da origem sem julgar (ver o docblock da
     * classe). O `status` do registro é a situação crua ("DEFERIDO"), que nunca é `'Positiva'` e
     * portanto não é confundida com certidão irregular pelo detector de alertas.
     *
     * ⚠️ `emissao_data` fica de fora de propósito: a origem não informa quando a licença foi
     * concedida, e o `CertidaoRegistro` assume "hoje" nesse caso. Para esta fonte `emitida_em` é,
     * portanto, a data da CONSULTA — o dado que vale é `valida_ate`, que vem da origem.
     */
    public function blocoCertidao(array $bloco): array
    {
        $situacao = $bloco['dados']['situacao_licenca'] ?? null;

        // Sem situação não há documento a registrar (o `CertidaoRegistro` já recusaria).
        if (! is_string($situacao) || trim($situacao) === '') {
            return [];
        }

        // 🔴 Só situação VIGENTE vira registro. `CertidaoRegistro` só recusa o vocabulário dele
        // (INDISPONIVEL/NAO_ENCONTRADA/INDETERMINADO/EM ANDAMENTO) e o detector de vencimento só
        // exclui 'Positiva' — sem esta trava, uma licença CANCELADA/INDEFERIDA entrava em
        // `certidoes` e o alerta mandava "Renove antes do vencimento" para um documento que não
        // existe mais.
        if (! in_array(mb_strtoupper(trim($situacao)), self::SITUACOES_VIGENTES, true)) {
            return [];
        }

        return [
            'status' => trim($situacao),
            'data_validade' => $bloco['dados']['vencimento'] ?? null,
            'certidao_codigo' => $bloco['identificadores']['numero_licenca'] ?? null,
            'comprovante_arquivo' => $bloco['comprovante_arquivo'] ?? null,
        ];
    }

    protected function mapearSucesso(array $data): array
    {
        $vencimento = $this->texto($data['data_vencimento'] ?? null);
        $vencida = $this->vencida($vencimento);

        $licenca = $this->texto($data['licenca_sanitaria'] ?? null);
        $numeroLicenca = $this->ehNumeroDeLicenca($licenca) ? $licenca : null;

        return [
            'identificadores' => array_filter([
                'razao_social' => $this->texto($data['razao_social'] ?? null),
                'nome_fantasia' => $this->texto($data['nome_fantasia'] ?? null),
                // `normalizado_cnpj` é o dígito puro; o `cnpj` vem formatado pela origem.
                'cnpj' => $this->texto($data['normalizado_cnpj'] ?? ($data['cnpj'] ?? null)),
                'numero_licenca' => $numeroLicenca,
            ], fn ($v) => $v !== null),
            'dados' => array_filter([
                'situacao_licenca' => $this->texto($data['situacao'] ?? null),
                // Só fica aqui quando NÃO é número (ver `ehNumeroDeLicenca`).
                'licenca_sanitaria' => $numeroLicenca === null ? $licenca : null,
                'atividade_economica' => $this->texto($data['atividade_economica'] ?? null),
                'vencimento' => $vencimento,
                'endereco' => $this->texto($data['endereco'] ?? null),
                'observacoes' => $this->texto($data['observacoes'] ?? null),
            ], fn ($v) => $v !== null),
            // Flag, não veredito: a data está ali e comparar com hoje é aritmética. Só existe quando
            // a origem informou o vencimento — ausência de data não é licença vigente.
            'licenca_vencida' => $vencida,
            'mensagem' => $this->mensagemDe($data, $vencimento, $vencida),
        ];
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    /**
     * ⚠️ **O exemplo do painel e o dado real discordam sobre o que é `licenca_sanitaria`.** No painel
     * o campo vinha com a descrição da atividade ("COMÉRCIO VAREJISTA DE MERCADORIAS EM GERAL…"); no
     * smoke de 2026-07-30 veio o **número da licença** (`354560501-472-000113-1-2`), com a atividade
     * em `atividade_economica`.
     *
     * Como os dois formatos existem, o destino é decidido pelo VALOR: número (dígitos e separadores,
     * sem espaço) vira `numero_licenca` e sai rotulado "Licença nº", igual ao AVCB; texto continua em
     * `licenca_sanitaria`, rotulado "Licença sanitária". Rotular fixo daria "Licença nº: COMÉRCIO
     * VAREJISTA…" ou "Licença sanitária: 354560501-472-000113-1-2" — em algum dos dois casos a linha
     * mentiria.
     */
    private function ehNumeroDeLicenca(?string $valor): bool
    {
        return $valor !== null && preg_match('/^[0-9][0-9.\-\/]*$/', $valor) === 1;
    }

    /**
     * `DataBr::parse` porque o vencimento vem em `d/m/Y` e o Carbon padrão leria `m/d/Y`
     * (o bug de [[project-databr-parse-icone-painel]]). Data ilegível devolve `null`, não `false`:
     * "não sei se venceu" não pode virar "está vigente".
     */
    private function vencida(?string $vencimento): ?bool
    {
        $data = DataBr::parse($vencimento);

        return $data === null ? null : $data->endOfDay()->isPast();
    }

    private function mensagemDe(array $data, ?string $vencimento, ?bool $vencida): string
    {
        $situacao = $this->texto($data['situacao'] ?? null);

        $partes = [];
        $partes[] = $situacao === null
            ? 'A consulta não informou a situação da licença sanitária.'
            : "Licença sanitária estadual: {$situacao}.";

        if ($vencimento !== null) {
            $partes[] = $vencida === true
                ? "Vencida em {$vencimento}."
                : "Válida até {$vencimento}.";
        }

        return implode(' ', $partes);
    }
}
