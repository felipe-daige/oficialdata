<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria;
use App\Services\Consultas\Fontes\Concerns\FalhaTransitoriaEtapa2;
use App\Services\Consultas\Fontes\FonteGovBrInfoSimples;

/**
 * Certidão do TJSC — fluxo de 2 ETAPAS, no mesmo motor de TJMS/TJRJ/TJSP.
 *   Etapa 1 `tribunal/tjsc/pedido-certidao`: cadastra o pedido → devolve `numero_pedido`.
 *   Etapa 2 `tribunal/tjsc/obter-certidao`: confere/emite → PDF + veredito.
 *
 * ⚠️ **Etapa 1 exige credencial do solicitante (GOV.BR ou A1); a etapa 2 NÃO.**
 * Fase de validação usa a credencial de SISTEMA do `.env` (decisão de 2026-07-31); antes da
 * liberação pública passa a ser o certificado A1 do próprio usuário. Ver `TjspPedidoCertidaoFonte`.
 *
 * Contrato: `docs/provedores/infosimples/README.md` §4.6. Etapa 1: `instancia`✅ (1 = 1º grau · 2 = 2º grau),
 * `tipo`✅ (`criminal`·`civel`·`eleitoral`), `nome`✅, `uf`✅, `municipio`✅, `email`✅,
 * `finalidade_certidao` (default "Verificação"), `cpf`/`cnpj`, e para PF ainda
 * `rg`/`orgao_expedidor`/`nome_mae`/`nome_pai`/`birthdate` (ISO). **Prazo declarado: até 5 dias
 * úteis** — daí o backoff mais longo que o do TJSP, que não declara prazo.
 * Etapa 2: `numero_pedido`✅ + `cpf`/`cnpj` → `conseguiu_emitir_certidao_negativa`,
 * `numero_certidao`, `data_emissao`, `hora_emissao`, `tipo_certidao`, `site_receipt`.
 * **Sem `data_validade`.**
 *
 * Como no TJSP, NÃO é gated por UF: a pergunta é se há processo correndo em Santa Catarina, e o
 * consultado pode ser de qualquer estado. `uf`/`municipio` identificam no formulário.
 *
 * **PF: RG, órgão expedidor, filiação e nascimento são OPCIONAIS** — no contrato eles não têm o ✅
 * dos obrigatórios, e a tela real do eSAJ (conferida no TJSP em 2026-07-31) oferece
 * "Declaro não conhecer..." para cada um. Vão junto quando o alvo os tiver, e a fonte roda sem eles.
 * ⚠️ Exigi-los, como esta classe fazia ao nascer, fazia a fonte **sumir para quase todo CPF**: RG não
 * se deriva do documento e quase nunca está no cadastro. O RG NÃO entra no perfil durável.
 */
class TjscPedidoCertidaoFonte extends FonteGovBrInfoSimples implements FonteDuasEtapas, FonteEtapa2FalhaTransitoria
{
    use FalhaTransitoriaEtapa2;

    public function chave(): string
    {
        return 'certidao_tjsc';
    }

    public function slug(): string
    {
        return 'tribunal/tjsc/pedido-certidao';
    }

    public function slugObter(array $alvo): string
    {
        return 'tribunal/tjsc/obter-certidao';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_tjsc', 2.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function aplicavelPara(array $alvo): bool
    {
        if (! filled(config('advocacia.email_solicitante')) || ! $this->temCredencialGovBr()) {
            return false;
        }

        // Só os ✅ do contrato: nome, uf, municipio, email (+ instancia/tipo, que saem de config).
        // RG, órgão expedidor, filiação e nascimento são OPCIONAIS — o formulário do eSAJ tem
        // "Declaro não conhecer..." para cada um (conferido na tela real do TJSP em 2026-07-31).
        // Exigi-los fazia a fonte sumir para quase todo CPF: RG não se deriva do documento e
        // raramente está no cadastro. Vão junto quando existirem, e só isso.
        return $this->nomeDe($alvo) !== ''
            && trim((string) ($alvo['uf'] ?? '')) !== ''
            && trim((string) ($alvo['municipio'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (! $this->temCredencialGovBr()) {
            return 'A certidão do TJSC exige login do solicitante (GOV.BR ou certificado digital), '
                .'que ainda não está configurado.';
        }

        if ($this->nomeDe($alvo) === '') {
            return $this->ehPf($alvo)
                ? 'O TJSC exige o nome completo do consultado — indisponível no cadastro deste CPF.'
                : 'O TJSC exige a razão social do consultado — indisponível no cadastro deste CNPJ.';
        }

        return 'O TJSC exige UF e município do consultado — indisponíveis no cadastro.';
    }

    public function params(array $alvo): array
    {
        // `parent::params()` já traz o documento do alvo + a credencial do solicitante.
        $params = parent::params($alvo) + [
            'nome' => $this->nomeDe($alvo),
            'uf' => strtoupper(trim((string) ($alvo['uf'] ?? ''))),
            'municipio' => trim((string) ($alvo['municipio'] ?? '')),
            'email' => (string) config('advocacia.email_solicitante'),
            // 1 = 1º grau. O 2º grau é OUTRA certidão e outra cobrança — nunca as duas no mesmo
            // pedido. `tipo` idem: cível, criminal e eleitoral são pedidos distintos.
            'instancia' => (string) config('advocacia.tjsc.instancia', '1'),
            'tipo' => (string) config('advocacia.tjsc.tipo', 'civel'),
            // Grafia EXATA do formulário de origem (§5.4). O contrato traz "Verificação".
            'finalidade_certidao' => (string) config('advocacia.tjsc.finalidade', 'Verificação'),
        ];

        if (! $this->ehPf($alvo)) {
            return $params;
        }

        return $params + array_filter([
            'rg' => trim((string) ($alvo['rg'] ?? '')),
            'orgao_expedidor' => trim((string) ($alvo['orgao_expedidor'] ?? '')),
            'nome_mae' => trim((string) ($alvo['nome_mae'] ?? '')),
            'nome_pai' => trim((string) ($alvo['nome_pai'] ?? '')),
            // `birthdate` é SEMPRE ISO 8601 com zeros (§5.4).
            'birthdate' => $this->nascimentoIso($alvo),
        ], fn ($v) => $v !== '');
    }

    /** Etapa 1 bem-sucedida: pedido SOLICITADO, ainda não emitido. Bloco pendente âmbar. */
    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO,
            'certidao_codigo' => null,
            'emissao_data' => null,
            'data_validade' => null,
            'mensagem' => 'Certidão solicitada ao TJSC. A emissão pode levar até 5 dias úteis; '
                .'você será avisado quando a certidão estiver disponível.',
        ];
    }

    public function extrairCorrelacao(array $data): array
    {
        $numero = trim((string) ($data['numero_pedido'] ?? ''));

        return $numero === '' ? [] : ['numero_pedido' => $numero];
    }

    /** Etapa 2 é SEM credencial (§4.6): só o número do pedido + o documento do alvo. */
    public function paramsObter(array $alvo, array $correlacao): array
    {
        $documento = $this->ehPf($alvo)
            ? ['cpf' => preg_replace('/[^0-9]/', '', (string) ($alvo['cpf'] ?? $alvo['documento'] ?? ''))]
            : ['cnpj' => preg_replace('/[^0-9]/', '', (string) ($alvo['cnpj'] ?? $alvo['documento'] ?? ''))];

        return $documento + ['numero_pedido' => (string) ($correlacao['numero_pedido'] ?? '')];
    }

    /**
     * ⚠️ **PROVADO EM SMOKE (2026-07-31, pedido 7244736):** enquanto o tribunal não emite, a etapa 2
     * NÃO devolve `200` com campos vazios — devolve **`620` billable (R$ 0,20)** com a mensagem
     * *"O seu pedido está em processamento. Por favor, aguarde o prazo informado no momento do
     * requerimento para realizar o download da certidão."*
     *
     * Sem este override o `620` cairia em **falha terminal** no `CertidaoPedidoService`: o cliente
     * pagaria o pedido e nunca receberia a certidão que o tribunal vai emitir dias depois. É o
     * cenário que o próprio serviço documenta como o pior.
     *
     * O match é pela mensagem, não pelo código: `620` também é o "o órgão recusou" genérico, e
     * tratar todo `620` como "aguarde" faria o pedido pollar até o teto contra um erro real.
     */
    public function etapa2AindaProcessando(array $raw): bool
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        return (bool) preg_match('/em\s+processamento|aguarde\s+o\s+prazo/iu', $erros);
    }

    public function mapearObter(array $data): array
    {
        $numeroCertidao = trim((string) ($data['numero_certidao'] ?? ''));
        $negativa = $data['conseguiu_emitir_certidao_negativa'] ?? null;

        // Ainda não emitiu: nem código, nem pronunciamento.
        if ($numeroCertidao === '' && ! is_bool($negativa)) {
            return ['pronta' => false, 'bloco' => []];
        }

        // ⚠️ Divergência DELIBERADA do TJRJ, pela regra da casa (vinda da `antecedentes_sp`):
        // `conseguiu_emitir_certidao_negativa: false` com TODOS os campos vazios é FALHA DE EMISSÃO,
        // não "Positiva". Ler como Positiva acusaria de ter processo quem só esbarrou num erro da
        // origem. Vira INDETERMINADO — pronta (não queima mais polls pagos), sem acusar ninguém.
        if ($negativa === false && $numeroCertidao === '' && blank($data['data_emissao'] ?? null)) {
            return [
                'pronta' => true,
                'bloco' => [
                    'status' => 'INDETERMINADO',
                    'certidao_codigo' => null,
                    'emissao_data' => null,
                    'data_validade' => null,
                    'comprovante' => $data['site_receipt'] ?? null,
                    'mensagem' => 'O TJSC não conseguiu emitir a certidão para este pedido. '
                        .'Isso não afirma nem nega a existência de processos.',
                ],
            ];
        }

        // ⚠️ Aqui o campo NÃO é o `nada_consta` das irmãs — é `conseguiu_emitir_certidao_negativa`,
        // e a diferença de nome é diferença de semântica: `false` COM certidão emitida significa
        // que o documento que saiu é o POSITIVO, não que a flag falhou. Por isso esta fonte não
        // usa o `VereditoNadaConsta` no ramo do `false`: generalizar aqui transformaria positivo
        // real — o achado pelo qual se paga — em INDETERMINADO. O ramo ambíguo (`false` sem
        // certidão e sem data) já vira INDETERMINADO no guard acima.
        //
        // 🔴 O que ESTAVA errado era a AUSÊNCIA: `$negativa !== false` mandava `null` para
        // "Negativa", um nada-consta que a origem nunca afirmou. Liberar quem não deveria passar
        // custa tanto quanto acusar quem está limpo.
        $status = match (true) {
            $negativa === false => 'Positiva',
            $negativa === true => 'Negativa',
            default => 'INDETERMINADO',
        };

        return [
            'pronta' => true,
            'bloco' => [
                'status' => $status,
                'nada_consta' => $status === 'Negativa',
                'certidao_codigo' => $numeroCertidao !== '' ? $numeroCertidao : null,
                'emissao_data' => $this->emissao($data),
                'data_validade' => null, // o TJSC não devolve validade (§4.6)
                'comprovante' => $data['site_receipt'] ?? null,
                'mensagem' => $data['tipo_certidao'] ?? null,
            ],
        ];
    }

    /** SLA declarado de 5 dias úteis: conferir antes disso é pagar `obter` para ouvir "ainda não". */
    public function prazoInicialMinutos(): int
    {
        return (int) config('advocacia.tjsc.prazo_inicial_min', 360);
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $escala = (array) config('advocacia.tjsc.intervalos_min', [360, 720, 1440, 2880]);
        $idx = max(0, min($tentativa - 1, count($escala) - 1));

        return (int) ($escala[$idx] ?? 2880);
    }

    public function maxVerificacoes(): int
    {
        return (int) config('advocacia.tjsc.max_verificacoes', 6);
    }

    /** `data_emissao` + `hora_emissao` quando a origem separa as duas (§4.6). */
    private function emissao(array $data): ?string
    {
        $dia = trim((string) ($data['data_emissao'] ?? ''));
        $hora = trim((string) ($data['hora_emissao'] ?? ''));

        if ($dia === '') {
            return null;
        }

        return $hora === '' ? $dia : "{$dia} {$hora}";
    }

    /** Nascimento em ISO 8601 com zeros — a origem não aceita outro formato (§5.4). */
    private function nascimentoIso(array $alvo): string
    {
        $bruto = trim((string) ($alvo['birthdate'] ?? ($alvo['data_nascimento'] ?? '')));
        if ($bruto === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $bruto)) {
            return $bruto;
        }

        // `DataBr::parse` e não `Carbon::parse`: em data d/m/Y o Carbon lê o mês no lugar do dia.
        return \App\Support\DataBr::parse($bruto)?->format('Y-m-d') ?? '';
    }

    private function ehPf(array $alvo): bool
    {
        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF';
    }

    private function nomeDe(array $alvo): string
    {
        return $this->ehPf($alvo)
            ? trim((string) ($alvo['nome'] ?? ''))
            : trim((string) ($alvo['razao_social'] ?? ''));
    }
}
