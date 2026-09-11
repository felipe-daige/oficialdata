<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Captcha\CapSolver;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/**
 * JUCESP — busca INVERSA do sócio lida DIRETO no portal, por robô próprio. **R$ 0,00 de provedor.**
 *
 * Gêmea gratuita da {@see JucespNireSocioFonte} (InfoSimples, R$ 0,28). Mesma origem, mesmo dado:
 * a paga também raspa o `jucesponline.sp.gov.br` por baixo — só que cobrando. O pareamento vive em
 * `CaminhoDiretoResolver::CAMINHOS_DIRETOS`, então o cliente compra `jucesp_nire_socio` e não
 * precisa saber por onde saiu.
 *
 * ## Paridade MEDIDA, não presumida (2026-09-09)
 *
 * Mesmo alvo (CPF 230.046.588-44, sócio das 20.000 cotas da SD STUDENT TRAVEL LTDA), no mesmo dia:
 *
 *     InfoSimples (paga)  → 7 empresas, R$ 0,28
 *     robô próprio        → 7 empresas, R$ 0,00  ← as MESMAS sete, mesmos NIREs
 *
 * 🔴 **A paridade exigiu destravar as INATIVAS.** No padrão o portal devolve 4 das 7, porque filtra
 * por empresa ativa; a paga manda `inclui_inativas=1`. Trocar o caminho sem isso perderia 3 de 7
 * em silêncio — e numa diligência de patrimônio a empresa que o alvo DEIXOU é justamente a que
 * interessa. Ver `CHECK_SOMENTE_ATIVAS` em `docker/rpa/src/jucesp/busca.js`.
 *
 * ## O captcha
 *
 * A origem pede um código de imagem de 5 caracteres depois de algumas buscas na mesma conta — e
 * desde ~10 consultas no dia ele aparece já na primeira. Quem resolve é o {@see CapSolver}
 * (`resolverImagem`, ~0,2 s), porque a chave mora no Laravel; o robô só recorta o desafio da TELA
 * e digita a resposta NA MESMA ABA. Recortar da tela, e não baixar `CaptchaImage.aspx?guid=…`, é
 * obrigatório: servir a imagem de novo ROTACIONA o desafio e invalida o que foi resolvido.
 *
 * 🔴 **Vazio nunca é inventado aqui.** O robô só devolve `VAZIO` quando a origem escreveu "não
 * encontrou nenhuma empresa correspondente"; captcha, sessão perdida ou layout novo viram FALHA.
 * E se a origem CONTA empresas e a leitura extrai zero linha, isso é o parser quebrado, não
 * ausência de vínculo — também é falha. A fonte paga passou 6 semanas fora da vitrine por causa de
 * um vazio que parecia resposta, e essa lição está gravada nos dois lados do código.
 */
class JucespNireSocioDiretaFonte extends JucespNireSocioFonte
{
    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private ?CapSolver $captcha = null,
    ) {
        $this->captcha ??= app(CapSolver::class);
    }

    public function chave(): string
    {
        return 'jucesp_nire_socio_direta';
    }

    /** Não passa por provedor pago: o slug da InfoSimples não se aplica a este caminho. */
    public function slug(): string
    {
        return '';
    }

    /**
     * O robô, e não a InfoSimples. Quem faz o trabalho — inclusive o laço do captcha — é o
     * {@see \App\Services\Consultas\Providers\JucespProvider}; esta classe só declara o produto.
     */
    public function provider(): string
    {
        return 'jucesp';
    }

    public function custoCreditos(): float
    {
        return 0.0;
    }

    /**
     * Exige o robô E o solucionador. Sem o CapSolver a fonte roda até o primeiro captcha e para —
     * e como o captcha hoje aparece na primeira busca, isso seria uma fonte que quase nunca
     * entrega. Melhor não se declarar pronta do que falhar na frente do cliente.
     */
    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true)
            && $this->rpa->configurado()
            && $this->captcha->configurado();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * O documento vai com MÁSCARA, como na paga — o robô normaliza de novo do lado de lá, mas a
     * regra é a mesma e está medida: `txtDocumentoSocio` é busca textual, e dígito cru casa com
     * nada. Ver o teste `o documento vai COM MÁSCARA`.
     */
    public function params(array $alvo): array
    {
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? ''));

        return ['documento' => Documento::formatar($documento) ?? $documento];
    }
}
