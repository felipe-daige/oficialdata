<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Fontes\Concerns\VereditoNadaConsta;
use App\Support\Documento;

/**
 * Certidão CÍVEL do **MPSP** — procedimentos extrajudiciais do Ministério Público de São Paulo.
 *
 * É o item que o checklist de due diligence paulista chama de "Certidão Cível (MPSP)". Atesta a
 * existência de procedimentos cíveis do MPSP em improbidade administrativa, saúde pública, meio
 * ambiente, consumidor, habitação e urbanismo, entre outras áreas.
 *
 * 🔴 **Origem GRATUITA, robô próprio, R$ 0 de provedor.** O portal expede pela internet sem login;
 * o único custo é o captcha (~R$ 0,02) e o nó de RPA. Não confundir com o `mp_sp_inquerito_civil`
 * do catálogo, que é revenda InfoSimples e responde outra pergunta — aquele lista inquéritos
 * civis, este é a CERTIDÃO com código de validação.
 *
 * 🔴 **O veredito sai do TEXTO do PDF, lido por `pdftotext` no contêiner.**
 *
 * ⚠️ Extração manual de literais NÃO funciona nesta família e a conclusão fácil engana: a fonte é
 * CID com `ToUnicode` identidade, então ler os literais à mão devolve substituição sequencial
 * (`UVWXYZ[X\]^_`) e parece que "o texto não é extraível". **Não é verdade** — o poppler
 * implementa o mapeamento de verdade e devolve a frase inteira. Foi assim que o `NADA CONSTA`
 * apareceu, depois de meio dia concluindo o contrário.
 *
 * ⚠️ **A página de validação NÃO serve para isto**, e chegou a ser tentada: o `onclick` é
 * `FazerValidacaoCertidao(this)` e o JS aponta para `Relatorio/GerarRelatorioCertidaoCriminalCivel?q=`
 * — o MESMO endpoint da emissão. Ela reserve o documento, não um veredito em texto. (O botão ainda
 * nasce `disabled` e só o callback do widget real do reCAPTCHA o habilita.) Não reabrir esse caminho.
 *
 * ⚠️ **A criminal NÃO acompanha.** Mesmo fluxo, mesmo endpoint, e a origem devolve `Erro 400`
 * (3 medições em 2026-09-09, PF e PJ). O provider aceita `Criminal` para o dia em que voltar não
 * exigir deploy, mas não existe fonte publicada para ela.
 *
 * ⚠️ **A origem limita cadência**: ~10 pedidos numa hora e ela começa a falhar de formas variadas.
 * Por isso a falha do provider é `retry` por padrão.
 */
class CertidaoMpspCivelFonte implements Fonte, FonteDocumentoVigente
{
    use VereditoNadaConsta;

    public function chave(): string
    {
        return 'certidao_mpsp_civel';
    }

    public function provider(): string
    {
        return 'rpa_mpsp';
    }

    /** Identifica o serviço; não é endpoint de origem (quem navega é o robô). */
    public function slug(): string
    {
        return 'mpsp/certidao-civel';
    }

    /** Sem variação por alvo: o robô navega sempre a mesma tela. */
    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function fornece(): array
    {
        return ['certidao_mpsp_civel'];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_mpsp_civel', 1.00);
    }

    /**
     * Gate de lançamento. `rpa.mpsp.captcha.sitekey` entra na conta porque sem ela o robô sai, paga
     * a navegação e o formulário não submete — falhar antes é de graça.
     */
    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true)
            && filled(config('rpa.token'))
            && filled(config('rpa.mpsp.captcha.sitekey'));
    }

    /**
     * 🔴 NÃO gateia por UF, e é decisão de produto: o MPSP registra procedimento sobre quem ATUA em
     * São Paulo, não sobre quem tem sede aqui. Empresa de fora que responde a inquérito civil
     * paulista é exatamente o caso que a diligência quer achar — barrar por domicílio esconderia o
     * achado. O que a origem exige é nome e documento, e é isso que se verifica.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->nomeDe($alvo) !== '' && $this->documentoDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão do MPSP exige o nome completo (ou a razão social) do consultado, que não '
            .'veio no cadastro deste documento. Nada foi cobrado.';
    }

    public function params(array $alvo): array
    {
        return [
            'tipo_certidao' => 'Civil',
            'tipo_pessoa' => Documento::ehCpf($this->documentoDe($alvo)) ? 'PF' : 'PJ',
            'nome' => $this->nomeDe($alvo),
            'documento' => $this->documentoDe($alvo),
        ];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return [];
        }

        $arquivo = trim((string) ($raw['arquivo_rpa'] ?? ''));
        $texto = (string) ($raw['texto'] ?? '');
        $emissao = $this->apenasData($raw['emitida_em'] ?? null);

        // A flag não existe nesta origem: quem se pronuncia é a frase da certidão. Mesmo trait das
        // certidões de tribunal, e pelo mesmo motivo — texto vence, e sem texto é INDETERMINADO.
        $status = $this->vereditoNadaConsta(null, $texto);

        return [
            $this->chave() => [
                'status' => $status,
                'nada_consta' => $status === 'Negativa',
                'certidao_codigo' => $raw['codigo_validacao'] ?? null,
                'emissao_data' => $emissao,
                'data_validade' => $this->validadeAPartirDe($emissao, $texto),
                'nome' => $raw['nome'] ?? null,
                // Caminho relativo do RPA; o job o adota e escreve o `arquivo_path` de verdade.
                'arquivo_rpa' => $arquivo !== '' ? $arquivo : null,
                'arquivo_path' => null,
                'mensagem' => $status === 'INDETERMINADO'
                    ? 'A certidão do MPSP foi emitida e guardada em Meus Arquivos, mas não foi possível '
                        .'ler o teor do documento automaticamente. Abra o PDF para conferir.'
                    : null,
            ],
        ];
    }

    /** Documento com vigência: alimenta `certidoes` e os alertas de vencimento. */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    /**
     * ⚠️ Só registra o que TEM arquivo. Pedido sem PDF não é documento vigente, e virar linha em
     * `certidoes` faria o alerta contar prazo de uma certidão que não existe.
     */
    public function blocoCertidao(array $bloco): array
    {
        if (blank($bloco['arquivo_path'] ?? null)) {
            return [];
        }

        return $bloco + ['comprovante_arquivo' => $bloco['arquivo_path']];
    }

    /** Onde o contêiner deixou o PDF, relativo a `storage/app`. */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    /**
     * Validade lida no PRÓPRIO texto ("até 30 dias de sua expedição"), não hardcodada: se o MPSP
     * mudar o prazo por resolução, a certidão nova já diz o número novo e nós acompanhamos. Sem a
     * frase, `null` — validade inventada faz o alerta de vencimento avisar na data errada.
     */
    protected function validadeAPartirDe(?string $emissao, string $texto): ?string
    {
        if ($emissao === null || ! preg_match('/at[ée]\s+(\d{1,3})\s+dias\s+de\s+sua\s+expedi/iu', $texto, $m)) {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($emissao)->addDays((int) $m[1])->toDateString();
    }

    protected function nomeDe(array $alvo): string
    {
        return trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''));
    }

    protected function documentoDe(array $alvo): string
    {
        return (string) Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
    }

    /** A origem devolve ISO com hora e fuso; o card mostra a data. */
    protected function apenasData(?string $iso): ?string
    {
        return is_string($iso) && preg_match('/^(\d{4}-\d{2}-\d{2})/', $iso, $m) ? $m[1] : null;
    }
}
