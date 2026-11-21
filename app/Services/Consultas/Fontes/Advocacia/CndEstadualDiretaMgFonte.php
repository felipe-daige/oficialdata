<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\SefazMg\SefazMgSessao;

/**
 * CND estadual de MINAS GERAIS emitida DIRETO no CDT da SEFAZ-MG, com certificado A1.
 *
 * 🔴 **Existe porque a `cnd_estadual` VENDE MG e NÃO ENTREGA.** Os dois caminhos pelo provedor estão
 * fechados, cada um por um motivo, ambos medidos em 2026-08-28: InfoSimples + GOV.BR devolve `620`
 * **faturado** (o portal exige que o titular do login autorize à mão, uma vez — R$ 0,40 saíram do
 * bolso do cliente no lote 433 por causa disso); InfoSimples + certificado A1 devolve `604`, porque
 * eles exigem os `pkcs12_*` cifrados num esquema que não é público. Aqui não há provedor no meio: o
 * certificado vai direto ao órgão e a origem é gratuita.
 *
 * **Mesmo desenho da `cnd_municipal_direta`:** não é produto novo, é CAMINHO DE EXECUÇÃO da
 * `cnd_estadual`. Quem escolhe é a UF do alvo, no `ProcessarConsultaJob` — o cliente compra "CND
 * Estadual" e não precisa saber por onde ela saiu. Por isso a fonte fica FORA da vitrine.
 *
 * 🔴 **CONSULTAR É EMITIR.** Cada execução gera uma certidão real, com código de autenticidade novo
 * e 90 dias de validade. Não há dry-run: nenhuma sonda "de conferência" pode existir neste caminho.
 *
 * ✅ **CPF e CNPJ** — o portal tem porta para os dois (`CIDADÃO` e `EMPRESA`), e ambas foram
 * medidas emitindo para TERCEIRO, não só para o titular do certificado. A porta de produtor rural
 * (por inscrição estadual) existe na origem e fica de fora daqui: o motor entrega documento, não IE.
 *
 * ⚠️ **A porta de CPF devolve o nome de qualquer pessoa física com cadastro em MG.** É certidão
 * pública, mas o alcance é o de dado pessoal — se a decisão de produto for tratá-la como sensível,
 * o gate é `advocacia.fontes_sensiveis`, não código aqui.
 *
 * Contrato, medições e armadilhas: `docs/plataforma/camada-consultas/sefaz-mg-cdt.md`.
 */
class CndEstadualDiretaMgFonte implements Fonte, FonteDocumentoOficialDaOrigem, FonteDocumentoVigente
{
    /** A única UF que este caminho atende. Estado novo é outro portal, não outra linha de config. */
    public const UF = 'MG';

    /** Resolvida no primeiro uso — ver a nota de boot em `SefazMgSessao`. */
    public function __construct(private ?SefazMgSessao $sessao = null) {}

    private function sessao(): SefazMgSessao
    {
        return $this->sessao ??= app(SefazMgSessao::class);
    }

    public function chave(): string
    {
        return 'cnd_estadual_direta_mg';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'sefaz_mg_cdt';
    }

    public function slug(): string
    {
        return 'sefaz-mg/cdt';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        $documento = $this->documento($alvo);

        return [
            'documento' => $documento,
            // A porta é escolhida pelo TAMANHO do documento, que é o que a origem separa em duas
            // telas. `ie` existe na origem e não é usada aqui — ver o docblock da classe.
            'tipo' => strlen($documento) === 11 ? 'cpf' : 'cnpj',
        ];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** A CDT sai com "Data de validade" explícita (medido: emissão + 90 dias). */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    /** O bloco já nasce no vocabulário do `CertidaoRegistro` — não há o que traduzir. */
    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_estadual_direta_mg', 1.00);
    }

    /**
     * Dois gates, e os dois têm de estar de pé: a liberação de produto e o certificado.
     *
     * Sem certificado configurado a fonte NÃO se anuncia pronta — assim o job nunca troca a
     * `cnd_estadual` do provedor por um caminho que não tem como autenticar, o que trocaria uma
     * consulta que ao menos falha explicando por outra que falha sem explicar.
     */
    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        ) && $this->sessao()->temCertificado();
    }

    /** Só Minas, e só com documento em mãos. */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->documento($alvo) !== '' && $this->ufDoAlvo($alvo) === self::UF;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->documento($alvo) === '') {
            return 'A CND estadual precisa do CNPJ ou CPF do consultado.';
        }

        return 'A emissão direta no portal da SEFAZ atende apenas Minas Gerais. '
            .'Para as demais UFs a consulta é a CND Estadual comum.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // 403 do CDT: a origem respondeu sobre o alvo, mas só entrega o documento a ele mesmo.
        // Sem PDF, sem validade e sem veredito de débito — ver `SefazMgCdtProvider::classificar`.
        if ($status === 'sucesso' && ($raw['restrita_contribuinte'] ?? false) === true) {
            return $this->bloco([
                'status' => \App\Support\CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE,
                'uf' => self::UF,
                'mensagem' => 'A SEFAZ-MG não emite esta certidão para terceiros. Pela regra do órgão, '
                    .'isso acontece quando a CDT é Positiva: por sigilo fiscal, ela só sai para o próprio '
                    .'contribuinte, com certificado digital no SIARE.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'sucesso') {
            return $this->bloco([
                // `status` (e não `status_consulta`) é o que o `CertidaoRegistro` lê para gravar a
                // certidão e o que o presenter usa para pintar o badge Negativa/Positiva.
                'status' => $this->veredito($raw),
                'uf' => self::UF,
                'certidao_codigo' => $this->texto($raw, 'codigo_autenticidade'),
                'emissao_data' => $this->texto($raw, 'data_emissao'),
                'data_validade' => $this->texto($raw, 'data_validade'),
                'contribuinte' => $this->texto($raw, 'nome'),
                'documento' => $this->texto($raw, 'identificacao'),
                'tipo_documento' => $this->texto($raw, 'tipo_identificacao'),
                // ⚠️ A origem devolveu `"-"` até para a CEMIG. Só sobe quando for valor de verdade
                // — publicar um travessão como inscrição estadual seria pior que não ter o campo.
                'inscricao_estadual' => $this->inscricaoEstadual($raw),
                'debitos' => $this->debitos($raw),
                'mensagem' => $this->frase($raw),
                // Lido e APAGADO pelo job depois de arquivar o PDF — nunca chega ao banco.
                'comprovante_bytes_base64' => $raw['certidao_pdf_base64'] ?? null,
                'comprovante_sha256' => $raw['certidao_pdf_sha256'] ?? null,
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /**
     * `situacao` da origem → vocabulário do `CertidaoRegistro`.
     *
     * 🔴 O veredito sai da `situacao`, NUNCA de `debitos` estar vazio. Relação ausente não é relação
     * vazia — foi assim que 14 fontes de lista chegaram a dizer "nada consta" sem a origem ter dito
     * nada (ver [[project-falso-nada-consta-lista]]). Aqui, situação que não reconhecemos vira
     * INDETERMINADO e o documento segue anexado: quem lê decide.
     */
    private function veredito(array $raw): string
    {
        $situacao = mb_strtolower(trim((string) ($raw['situacao'] ?? '')));

        if ($situacao === '') {
            return 'INDETERMINADO';
        }

        if (str_contains($situacao, 'efeito de negativa')) {
            return 'Positiva com efeito de negativa';
        }

        return match ($situacao) {
            'negativa' => 'Negativa',
            'positiva' => 'Positiva',
            default => 'INDETERMINADO',
        };
    }

    private function frase(array $raw): string
    {
        return match ($this->veredito($raw)) {
            'Negativa' => 'Certidão negativa da SEFAZ-MG: não constam débitos tributários '
                .'com a Fazenda Pública do Estado de Minas Gerais.',
            'Positiva com efeito de negativa' => 'Certidão positiva com efeito de negativa da SEFAZ-MG: '
                .'há débitos, mas com exigibilidade suspensa ou garantida.',
            'Positiva' => 'Certidão positiva da SEFAZ-MG: constam débitos tributários '
                .'com a Fazenda Pública do Estado de Minas Gerais.',
            default => 'A SEFAZ-MG emitiu a certidão, mas a situação declarada ('
                .trim((string) ($raw['situacao'] ?? '—')).') não foi reconhecida. O documento está anexado.',
        };
    }

    /**
     * A relação de débitos, quando a origem a manda.
     *
     * `null` quando a chave nem veio — o que é diferente de ter vindo vazia. Lista vazia só é
     * afirmação de "não há débito" porque a origem a mandou vazia.
     */
    private function debitos(array $raw): ?array
    {
        $debitos = $raw['debitos'] ?? null;

        return is_array($debitos) ? $debitos : null;
    }

    private function inscricaoEstadual(array $raw): ?string
    {
        $ie = trim((string) ($raw['inscricao_estadual'] ?? ''));

        return ($ie === '' || $ie === '-') ? null : $ie;
    }

    private function texto(array $raw, string $chave): ?string
    {
        $valor = trim((string) ($raw[$chave] ?? ''));

        return $valor !== '' ? $valor : null;
    }

    /**
     * A UF que decide o caminho.
     *
     * Vem do cadastro do alvo (a fonte `cadastro` a preenche para PJ). Alvo CPF só chega aqui com
     * a UF na ficha — mesma dependência da `cnd_municipal_direta`, e pelo mesmo motivo.
     */
    private function ufDoAlvo(array $alvo): string
    {
        return strtoupper(trim((string) ($alvo['uf'] ?? '')));
    }

    private function documento(array $alvo): string
    {
        return preg_replace(
            '/\D/',
            '',
            (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''),
        ) ?? '';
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
