<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\FonteCodigoNoPdf;
use App\Services\Consultas\Contracts\FonteComercial;
use App\Services\Consultas\Dto\CndtConsultaV1;
use App\Services\Consultas\Dto\CndtResultadoV1;
use App\Services\Consultas\Manifesto\ManifestoCodigo;
use App\Services\Consultas\Manifesto\ManifestoFonte;
use App\Services\Rpa\CndtDisponibilidade;
use App\Support\Egresso\Egresso;

class CndtFonte extends FonteCertidaoInfoSimples implements FonteCodigoNoPdf, FonteComercial, \App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem
{
    public function chave(): string
    {
        return 'cndt';
    }

    public function slug(): string
    {
        return 'tribunal/tst/cndt';
    }

    /**
     * De quem a CNDT vem HOJE. Troca STAGED (decisão do Felipe, 2026-09-01): `infosimples` até o
     * RPA próprio (`docs/provedores/tst/cndt-tst.md`) estar provado; então `CONSULTAS_CNDT_PROVIDER`
     * vira `rpa_cndt`, reversível sem deploy. `slug()` e `custoCreditos()` seguem válidos — o slug
     * InfoSimples só é usado enquanto este valor é `infosimples`.
     */
    public function provider(): string
    {
        return (string) config('consultas.cndt_provider', 'infosimples');
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cndt', 0.40);
    }

    /**
     * O gate segue o provider ativo — a flip de `consultas.cndt_provider` é o interruptor ÚNICO.
     *
     * - `rpa_cndt`: **o disjuntor próprio da CNDT fechado** ({@see CndtDisponibilidade}), e mais
     *   nada. ⚠️ Até 2026-09-05 este ramo também exigia `rpa.ativo` + `rpa.token`, porque a
     *   emissão saía pelo contêiner. A origem virou API JSON e a fonte passou a falar HTTP direto
     *   ({@see \App\Services\Consultas\Cndt\CndtOrigem}): manter o gate do contêiner deixaria a
     *   CNDT fora da venda toda vez que o RPA caísse ou o token mudasse, por uma dependência que
     *   não existe mais. A trava de emissão
     *   (`rpa.cndt.permitir_emissao`) NÃO entra aqui de propósito — com ela fechada a fonte aparece
     *   no catálogo com o preço certo e a execução devolve um "indisponível" explícito, em vez de o
     *   card sumir sem dizer por quê (mesma escolha do TJMG). O disjuntor É diferente: quando a
     *   origem/OCR degrada, tirar a fonte do catálogo é o comportamento certo — não adianta oferecer
     *   o que não emite, e sem fallback automático (decisão: a revenda custa ~16× no pico).
     * - `infosimples` (default): o gate herdado (`infosimples_ativo` + token).
     */
    public function pronta(): bool
    {
        if ($this->provider() === 'rpa_cndt') {
            // O caminho próprio fala com o TST pelo App\Support\Egresso (ponto `cndt`).
            return Egresso::pronto('cndt') && ! (new CndtDisponibilidade)->degradada();
        }

        return parent::pronta();
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    /**
     * Declaração comercial da fonte (F4 · playbook Fase 9). Vale para o ramo ATIVO em produção
     * (`rpa_cndt`); a InfoSimples é fallback legado por toggle e antecede o contrato tipado.
     *
     * Borda declarada por AUSÊNCIA: a `CndtFonte` NÃO implementa `FonteNaoIdempotente` — reemitir
     * CNDT é grátis na origem e devolve certidão nova a cada vez. É retry-bounded (o teto de
     * `rpa.cndt.tentativas_captcha` basta), sem `idempotency_key`; cada tentativa custa 1 solve.
     *
     * `codigos`: o `RpaCndtProvider` devolve `retry`/`fatal` com httpCode interno (0/422/502) — a
     * tabela abaixo é o mapa desses desfechos para o catálogo 6xx (`config('consultas.codigos')`),
     * com a regra de dinheiro por classe. Renumerar o provider fica para depois.
     *
     * `latenciaP95Segundos` fica `null` até o primeiro lote real (medido: desafio ~6–8 s + OCR
     * 2Captcha ~5 s ≈ ~13 s na 1ª tentativa — 3 smokes, `docs/provedores/tst/cndt-smokes.md`).
     */
    public function manifesto(): ManifestoFonte
    {
        return new ManifestoFonte(
            chave: $this->chave(),
            versao: 'v1',
            nomePublico: 'Certidão Negativa de Débitos Trabalhistas (CNDT)',
            orgao: 'Tribunal Superior do Trabalho — Conselho Superior da Justiça do Trabalho (TST/CSJT)',
            descricao: 'Emite a CNDT em nome de um CPF ou CNPJ direto do portal oficial do TST '
                .'(cndt-certidao.tst.jus.br) e classifica o PDF nos três desfechos legais: negativa, '
                .'positiva com efeitos de negativa (regular) e positiva.',
            jurisdicao: ['BR'],
            entradaDto: CndtConsultaV1::class,
            saidaDto: CndtResultadoV1::class,
            codigos: [
                new ManifestoCodigo(200, 'sucesso', 'certidão emitida (negativa, positiva com efeitos de negativa, ou positiva)', estorna: false, retenta: false),
                new ManifestoCodigo(613, 'retry', 'captcha não resolvido no teto de tentativas, sessão JSF expirada, ou a origem serviu o ramo reCAPTCHA de contingência', estorna: true, retenta: true),
                new ManifestoCodigo(615, 'retry', 'portal do TST fora do ar ou instável', estorna: true, retenta: true),
                new ManifestoCodigo(604, 'fatal', 'layout JSF da origem mudou (forma inesperada / seletor ausente) — precisa de correção nossa', estorna: true, retenta: false),
                new ManifestoCodigo(606, 'fatal', 'certidão emitida mas o PDF não pôde ser classificado, ou o alvo chegou sem CPF/CNPJ válido — defeito nosso, nunca acusa o participante', estorna: true, retenta: false),
            ],
            marcadores: [
                'retry-bounded: reemissão é grátis na origem; cada tentativa custa 1 solve de OCR; sem idempotency_key obrigatória',
                'síncrona: a origem gera o PDF na hora; sem protocolo, sem etapa 2 (latência ~13 s p50)',
                'documento entregue: o PDF é gravado por nós no volume e adotado pelo motor; nunca uma URL da origem',
            ],
            // Do smoke (`docs/provedores/tst/cndt-smokes.md`). O p95 fica `null` até o 1º lote real
            // — `RPA_CNDT_LATENCIA_P95_S` preenche sem deploy. Nunca estimativa: null é "não medido".
            latenciaP50Segundos: (int) config('rpa.cndt.latencia_p50_s', 13),
            latenciaP95Segundos: config('rpa.cndt.latencia_p95_s'),
            exemplo: 'tests/Fixtures/Consultas/cndt-v1-exemplo.json',
        );
    }

    /**
     * data[0] → bloco de `resultado_dados`.
     *
     * Ramo `rpa_cndt` (F4): o `data[0]` é a serialização de um {@see CndtResultadoV1}. Reidrata o
     * DTO e devolve a projeção dele — o DTO é a verdade, o bloco é a view. A projeção casa, chave a
     * chave e na mesma ordem, com o mapeamento InfoSimples abaixo (é o que garante "uma chave `cndt`
     * só, nada acima percebe").
     *
     * Ramo `infosimples` (fallback legado por toggle): o mapeamento direto de sempre.
     */
    protected function mapearSucesso(array $data): array
    {
        if ($this->provider() === 'rpa_cndt') {
            $dto = CndtResultadoV1::deProvider($data);

            if ($dto !== null) {
                return $this->comEnderecoDeConferencia($dto->projetarBloco());
            }
            // classe ilegível não deveria chegar aqui (o provider já barra em `fatal`); cai no
            // mapeamento genérico como defesa, sem inventar veredito.
        }

        return $this->comEnderecoDeConferencia([
            'status' => $this->statusCertidao($data), // Negativa / Positiva
            'certidao_codigo' => $data['certidao_codigo'] ?? ($data['numero_certidao'] ?? null),
            'emissao_data' => $data['emissao_data'] ?? null,
            'data_validade' => $data['validade_data'] ?? null,
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'mensagem' => $data['mensagem'] ?? null,
        ]);
    }

    /**
     * F5 — o número da CNDT é um identificador solto até se dizer ONDE conferi-lo. Com o par
     * (número, endereço), quem recebe o PDF por fora — anexo de processo, e-mail encaminhado —
     * consegue validar a certidão sem depender de nós. Ver {@see FonteCodigoNoPdf}.
     */
    private function comEnderecoDeConferencia(array $bloco): array
    {
        $codigo = trim((string) ($bloco['certidao_codigo'] ?? ''));

        if ($codigo !== '') {
            $bloco['validador_url'] = $this->urlValidador($codigo);
        }

        return $bloco;
    }

    /**
     * O número da CNDT vive na CAMADA DE TEXTO do PDF ("Certidão nº: 73893848/2026") — 6+ dígitos,
     * barra, ano. É o que um terceiro digita no portal do TST para conferir a autenticidade, e é
     * daqui que ele sai: o contêiner entrega o `textoPdf` (streams inflados + literais `(...)Tj`) e
     * o `RpaCndtProvider` chama este método sobre ele — a extração fina do documento oficial mora
     * no Laravel, não no RPA. Também roda no `CertidaoPedidoService` (fontes de 2 etapas) e nos
     * testes. O `{6,}` protege contra a referência legal "Lei nº 12.440/2011" (5 dígitos); datas
     * (`dd/mm/aaaa`) não casam porque têm só 2 dígitos antes da barra.
     */
    public function codigoValidador(string $textoDoPdf): ?string
    {
        return preg_match('/(\d{6,})\s*\/\s*(\d{4})/', $textoDoPdf, $m) === 1
            ? $m[1].'/'.$m[2]
            : null;
    }

    /**
     * Onde conferir a certidão. O TST valida por FORMULÁRIO (cpfCnpj + número + ano); não há deep
     * link com o número na URL, então o endereço é o da página de validação e o `$codigo` é o que
     * se digita lá.
     *
     * ⚠️ Era `inicio.faces` até 2026-09-05. Na modernização do portal aquela URL virou um `307`
     * para a raiz e a validação ganhou endereço próprio — o link do comprovante levava o cliente
     * para a home do TST, sem dizer o que fazer ali.
     */
    public function urlValidador(string $codigo): string
    {
        return 'https://cndt-certidao.tst.jus.br/consultarCertidao';
    }

    /**
     * Igual à base — o contrato de saída de `mapearSucesso` NÃO muda (uma chave `cndt` só, o RPA
     * serve escada fiscal E advocacia). O único acréscimo é `arquivo_rpa`: quando o provider é o
     * `rpa_cndt`, o PDF foi GRAVADO por nós no volume compartilhado e o `ProcessarConsultaJob` o
     * adota de lá (é o único ponto do fluxo com `userId`). A InfoSimples devolveria `site_receipt`
     * (uma URL), e a base já trata aquele caminho pelo `comprovanteDe()`.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);

        if ($status === 'sucesso') {
            $arquivo = $raw['data'][0]['arquivo_rpa'] ?? null;

            if (is_string($arquivo) && trim($arquivo) !== '' && isset($out[$this->chave()])) {
                $out[$this->chave()]['arquivo_rpa'] = trim($arquivo);
            }
        }

        return $out;
    }

    /**
     * Onde o contêiner de RPA deixou o PDF, relativo a `storage/app` (começa em `rpa/`). O job
     * adota o arquivo e escreve o `arquivo_path` de verdade. `null` no ramo InfoSimples.
     */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    /**
     * Bloco no vocabulário do `CertidaoRegistro`. No ramo RPA o job adota o PDF do volume e escreve
     * `arquivo_path`; aqui ele vira `comprovante_arquivo`. No ramo InfoSimples o job já preencheu
     * `comprovante_arquivo` a partir do `site_receipt`, e o bloco passa direto.
     */
    public function blocoCertidao(array $bloco): array
    {
        if (! empty($bloco['arquivo_path'])) {
            return $bloco + ['comprovante_arquivo' => $bloco['arquivo_path']];
        }

        return $bloco;
    }
}
