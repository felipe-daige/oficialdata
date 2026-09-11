<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria;
use App\Services\Consultas\Fontes\Concerns\FalhaTransitoriaEtapa2;
use App\Services\Consultas\Fontes\Concerns\VereditoNadaConsta;
use App\Services\Consultas\Fontes\FonteGovBrInfoSimples;

/**
 * Certidão Cível do TJSP de 1º grau **no eproc** — fluxo de 2 ETAPAS, no motor de TJMS/TJRJ.
 *   Etapa 1 `tribunal/tjsp/pedido-civel`: cadastra o pedido → devolve `numero_pedido`.
 *   Etapa 2 `tribunal/tjsp/obter-cert-1grau`: confere/emite → PDF + veredito.
 *
 * 🔴 **NÃO é duplicata da `certidao_tjsp_civel`, e confundir as duas custou 6 semanas de vitrine.**
 * O acervo cível do TJSP está partido em DOIS sistemas que não se enxergam, e cada certidão fala
 * de um: a família `pedido-certidao` (`esaj.tjsp.jus.br/sco`) responde pelo **SAJ**; esta
 * (`certidoes.tjsp.jus.br`) responde pelo **eproc** — e `instancia=1` é literalmente o rótulo
 * *"Comarcas/Turmas Recursais"* daquele formulário. O próprio TJSP manda **complementar uma com a
 * outra** desde 31/03/2025 (cível) e 05/11/2025 (falências). Vender só uma delas entrega meia
 * resposta. Medido em 2026-09-10, custo R$ 0:
 * `docs/verticais/imobiliaria/anexo-antecessores-sp.md#eproc`.
 *
 * ⚠️ **Etapa 1 exige credencial do solicitante (GOV.BR ou A1); a etapa 2 NÃO.** Por isso
 * `paramsObter()` não manda credencial — mandá-la seria dado de login trafegando à toa.
 *
 * **Fase de validação usa a credencial de SISTEMA do `.env`** (decisão do dono do repo em
 * 2026-07-31), como já fazem JUCESP e SIGEF. **Antes da liberação pública a credencial passa a ser
 * o certificado A1 do próprio usuário** — a troca é dentro de `credencialGovBr()`, e nem esta classe
 * nem `params()` mudam. A regra dura continua: **nunca custodiar senha GOV.BR de cliente.**
 *
 * NÃO é gated por UF, ao contrário do TJMS/TJRJ: aqueles são certidões de comarca da sede, e esta é
 * sobre processos que correm em São Paulo — empresa de qualquer estado pode ser parte no TJSP, e é
 * justamente esse o caso que se quer investigar. `uf`/`municipio` aqui identificam o consultado no
 * formulário, não delimitam jurisdição.
 *
 * Contrato: `docs/provedores/infosimples/README.md` §4.6. Params da etapa 1: `email`, `finalidade`,
 * PF `cpf`+`nome` · PJ `cnpj`+`razao_social`+`pais`+`uf`+`municipio`, `instancia` opcional
 * (1 = Comarcas/Turmas Recursais, default; 2 = 2º grau, só no cível) + credencial.
 * Etapa 2: `numero_pedido` + `cpf`/`cnpj`. Saída: `nada_consta`, `numero_certidao`, `data_emissao`,
 * `tipo_certidao`, `instancia`, `mensagem`, `site_receipt` (PDF). **Sem `data_validade`.**
 */
class TjspPedidoCertidaoFonte extends FonteGovBrInfoSimples implements FonteDuasEtapas, FonteEtapa2FalhaTransitoria
{
    use FalhaTransitoriaEtapa2;
    use VereditoNadaConsta;

    public function chave(): string
    {
        return 'certidao_tjsp';
    }

    public function slug(): string
    {
        return 'tribunal/tjsp/pedido-civel';
    }

    public function slugObter(array $alvo): string
    {
        return 'tribunal/tjsp/obter-cert-1grau';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_tjsp', 2.00);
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

        if ($this->ehPf($alvo)) {
            return $this->nomeDe($alvo) !== '';
        }

        return $this->nomeDe($alvo) !== ''
            && trim((string) ($alvo['uf'] ?? '')) !== ''
            && trim((string) ($alvo['municipio'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (! $this->temCredencialGovBr()) {
            return 'A certidão do TJSP exige login do solicitante (GOV.BR ou certificado digital), '
                .'que ainda não está configurado.';
        }

        if ($this->nomeDe($alvo) === '') {
            return $this->ehPf($alvo)
                ? 'O TJSP exige o nome completo do consultado — indisponível no cadastro deste CPF.'
                : 'O TJSP exige a razão social do consultado — indisponível no cadastro deste CNPJ.';
        }

        return 'O TJSP exige UF e município do consultado — indisponíveis no cadastro deste CNPJ.';
    }

    public function params(array $alvo): array
    {
        // `parent::params()` já traz o documento do alvo + a credencial do solicitante.
        $params = parent::params($alvo) + [
            'email' => (string) config('advocacia.email_solicitante'),
            // Grafia EXATA do formulário de origem (§5.4): catálogo hardcoded quebra em silêncio.
            // O exemplo do contrato traz "Confirmação"; sai por config para corrigir sem deploy.
            'finalidade' => (string) config('advocacia.tjsp.finalidade', 'Confirmação'),
        ];

        // 🔴 `instancia` vai nos DOIS ramos, e é o que define o PRODUTO: `1` = Comarcas/Turmas
        // Recursais, o nome que o TJSP dá à certidão do **eproc** de 1º grau. Até 2026-09-10 o
        // ramo PF o omitia e dependia do default da origem — um acordo tácito com terceiro que
        // ninguém observa: no dia em que o default mudasse, o cliente PF receberia outra certidão
        // sem um erro sequer aparecer. O 2º grau continua sendo OUTRA fonte
        // (`TjspCertidaoCivelSegundoGrauFonte`, `instancia=2` cravado), nunca um param deste pedido.
        //
        // ⚠️ `null` significa param AUSENTE, e é o contrato da irmã CRIMINAL:
        // `tribunal/tjsp/pedido-criminal` não publica `instancia` (§4.6), e mandar a chave assim
        // mesmo arriscaria `607` — billable. Quem varia a instância declara em `instancia()`;
        // este método não muda.
        $instancia = $this->instancia();
        if ($instancia !== null) {
            $params += ['instancia' => $instancia];
        }

        if ($this->ehPf($alvo)) {
            return $params + ['nome' => $this->nomeDe($alvo)];
        }

        return $params + [
            'razao_social' => $this->nomeDe($alvo),
            // `pais` é obrigatório para PJ e a grafia NÃO foi confirmada por smoke — por isso sai
            // por config em vez de literal: se a origem recusar, é 1 env, não 1 deploy. `607` é
            // billable, então este é o param a conferir primeiro se a etapa 1 falhar.
            'pais' => (string) config('advocacia.tjsp.pais', 'Brasil'),
            'uf' => strtoupper(trim((string) ($alvo['uf'] ?? ''))),
            'municipio' => trim((string) ($alvo['municipio'] ?? '')),
        ];
    }

    /**
     * A instância que ESTE produto pede, na grafia da origem — ou `null` quando o endpoint não
     * publica o param.
     *
     * 🔴 É a IDENTIDADE do card, não uma configuração: um filho que herdasse a instância errada
     * emitiria certidão de outra instância sem um erro sequer aparecer (a mesma classe de falha do
     * TJMG entregando cível por criminal). Por isso cada filho a DECLARA, em vez de mexer em
     * `params()` — onde o operador `+` já descartou override em silêncio uma vez
     * ([[feedback-array-mais-nao-sobrescreve]]).
     */
    protected function instancia(): ?string
    {
        return (string) config('advocacia.tjsp.instancia', '1');
    }

    /** Etapa 1 bem-sucedida: pedido SOLICITADO, ainda não emitido. Bloco pendente âmbar. */
    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO,
            'certidao_codigo' => null,
            'emissao_data' => null,
            'data_validade' => null,
            // O TJSP NÃO declara prazo (§4.6) — prometer "até N dias" seria inventar SLA de terceiro.
            'mensagem' => 'Certidão solicitada ao TJSP. O tribunal não informa prazo de emissão; '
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
     * "Ainda em processamento" disfarçado de erro. No TJSC — mesma família eSAJ — o smoke de
     * 2026-07-31 provou que a etapa 2 devolve **`620` billable** com *"O seu pedido está em
     * processamento. Aguarde o prazo informado"* enquanto o tribunal não emite, em vez de `200` com
     * campos vazios. Sem tratar isso, o `CertidaoPedidoService` marca FALHA TERMINAL e o cliente
     * paga sem nunca receber a certidão.
     *
     * ⚠️ **No TJSP isto é PRECAUÇÃO, não observação:** a etapa 2 daqui não chegou a ser exercitada
     * (a origem devolveu `609` nas tentativas de madrugada). Herdar o default `false` arriscaria o
     * pior caso; o custo de errar para o outro lado é apenas pollar até o teto. Confirmar a
     * mensagem real no primeiro `obter` que a origem responder.
     */
    public function etapa2AindaProcessando(array $raw): bool
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        return (bool) preg_match('/em\s+processamento|aguarde\s+o\s+prazo/iu', $erros);
    }

    public function mapearObter(array $data): array
    {
        $numeroCertidao = trim((string) ($data['numero_certidao'] ?? ''));
        $nadaConsta = $data['nada_consta'] ?? null;

        // Pronta = a origem já se pronunciou. `nada_consta === false` É pronunciamento (Positiva:
        // constam feitos) — condicionar a prontidão a `nada_consta` ser TRUE deixaria justamente o
        // resultado positivo, que é o achado que se paga para ter, em polling eterno até o teto.
        if ($numeroCertidao === '' && ! is_bool($nadaConsta)) {
            return ['pronta' => false, 'bloco' => []];
        }

        // A regra canônica vive no trait: o texto vence a flag, e `false` sozinho não acusa.
        // Ver `Concerns\VereditoNadaConsta` para o porquê e para as quatro fontes que já caíram.
        $status = $this->vereditoNadaConsta($nadaConsta, $data['mensagem'] ?? null);

        return [
            'pronta' => true,
            'bloco' => [
                'status' => $status,
                // Espelha o veredito, nunca a flag crua — os dois no mesmo bloco dizendo coisas
                // opostas é o que este bloco existe para impedir.
                'nada_consta' => $status === 'Negativa',
                'certidao_codigo' => $numeroCertidao !== '' ? $numeroCertidao : null,
                'emissao_data' => $data['data_emissao'] ?? null,
                'data_validade' => null, // o TJSP não devolve validade (§4.6)
                'comprovante' => $data['site_receipt'] ?? null,
                'mensagem' => $data['mensagem'] ?? ($data['tipo_certidao'] ?? null),
            ],
        ];
    }

    /** O TJSP não declara prazo: 1ª conferência conservadora, para não pagar `obter` à toa. */
    public function prazoInicialMinutos(): int
    {
        return (int) config('advocacia.tjsp.prazo_inicial_min', 120);
    }

    /** Backoff escalonado — cada conferência é chamada PAGA (~R$ 0,04 na etapa 2 do TJSP). */
    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $escala = (array) config('advocacia.tjsp.intervalos_min', [120, 360, 720, 1440]);
        $idx = max(0, min($tentativa - 1, count($escala) - 1));

        return (int) ($escala[$idx] ?? 1440);
    }

    public function maxVerificacoes(): int
    {
        return (int) config('advocacia.tjsp.max_verificacoes', 5);
    }

    private function ehPf(array $alvo): bool
    {
        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF';
    }

    /** Nome (PF) ou razão social (PJ) do consultado, que o formulário do TJSP exige em ambos. */
    private function nomeDe(array $alvo): string
    {
        return $this->ehPf($alvo)
            ? trim((string) ($alvo['nome'] ?? ''))
            : trim((string) ($alvo['razao_social'] ?? ''));
    }
}
