<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Tjdft\CertidaoTjdftDocumento;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\HoraBr;
use Carbon\Carbon;

/**
 * Certidões judiciais de distribuição do TJDFT pelo NUCER — produto próprio, sem revenda por baixo.
 *
 * Medido em 2026-09-15 com seis certidões reais (ver `TjdftCertidoesProvider`): a API pública do
 * tribunal emite em menos de meio segundo, de graça, sem captcha e sem login.
 *
 * 🟢 **ESTADUAL, e por norma.** Desde 19/09/2014 a emissão destas certidões é **atribuição
 * exclusiva do TJDFT** — não há circunscrição no formulário nem no contrato, e o documento declara
 * "1ª e 2ª Instâncias". Uma fonte cobre o Distrito Federal inteiro, nos dois graus: é o raro caso
 * em que a granularidade não precisa de mapa (compare com `TjmsPedidoFonte::comarca()`).
 *
 * 🔴 **Cobre apenas o POLO PASSIVO** — processos em que o consultado figura como RÉU ou requerido.
 * Não mostra onde a empresa é AUTORA. Sem isso escrito no card, o cliente lê "não tem processo"
 * quando o certo é "não é ré em processo nenhum" (§3.3 da spec). Está declarado com peso 4 em
 * `advocacia.catalogo_fontes`, que é onde o comprador lê ANTES de pagar.
 *
 * 🔴 **São TRÊS vereditos.** `CertidaoTjdftDocumento` separa NEGATIVA, POSITIVA e POSITIVA COM
 * EFEITOS NEGATIVOS, e este bloco os traduz para o vocabulário do `CertidaoBadge`.
 * ⚠️ O `status` da terceira é **"Positiva com efeitos de negativa"**, com o "de", e não a grafia do
 * tribunal ("COM EFEITOS NEGATIVOS"): `CertidaoBadge` decide regularidade por `str_contains('negativa')`,
 * e "negativos" NÃO contém "negativa" — escrever como a origem escreve carimbaria **Irregular em
 * vermelho** sobre uma certidão que não impede nada. A frase do tribunal fica na mensagem, onde é
 * citação, não classificação.
 *
 * ⚠️ **PF existe na origem e NÃO foi exercida.** O formulário atende pessoa física (primeiro nome
 * conferido contra a Receita, e filiação obrigatória nas certidões criminal e especial).
 * `aceitaPessoa()` devolver só PJ é recorte NOSSO —
 * [[feedback-aceitapessoa-mais-estreito-que-a-origem]] —, declarado em `foraDeCobertura()` para o
 * cliente ler antes do débito.
 */
abstract class TjdftDistribuicaoFonteBase implements Fonte, FonteCoberturaAlvo, FonteDocumentoVigente
{
    /** Constante `tipo_certidao` da API do NUCER (`CIVEL`, `FALENCIA_CONCORDATA`, …). */
    abstract protected function tipoCertidao(): string;

    /** Regex da natureza que o TÍTULO do PDF declara entre parênteses. */
    abstract protected function natureza(): string;

    /** Como o card fala do que esta certidão pesquisa, em português. */
    abstract protected function objeto(): string;

    /**
     * As ressalvas que acompanham o RESULTADO desta certidão — o que o cliente precisa saber para
     * LER o documento que recebeu, não para decidir comprá-lo.
     *
     * 🔴 **Existe porque o card não chega aqui.** As `especificidades` de
     * `advocacia.catalogo_fontes` são lidas só pela vitrine e pela tela de seleção; o
     * `ResultadoDetalhePresenter` não as enxerga. Quem compra vê o chip ANTES; quem lê o resultado
     * — e quem recebe o PDF encaminhado, e quem cola o trecho num parecer — vê só esta mensagem.
     * Ressalva que muda a leitura do veredito e fica apenas no card é ressalva que ninguém lê no
     * momento em que ela importa.
     *
     * 🔴 **Abstrato de propósito**, e não um default herdado, porque as quatro certidões do TJDFT
     * divergem nas DUAS direções:
     *  - a CÍVEL e a de FALÊNCIAS restringem-se ao **polo passivo** ("referentes à pessoa que
     *    figure no polo passivo da relação processual originária"); a CRIMINAL e a ESPECIAL **não**
     *    ("em nome da pessoa a respeito da qual foi solicitada a certidão"). Afirmar restrição que
     *    a origem não faz é tão errado quanto omitir a que ela faz;
     *  - a CRIMINAL só acusa **condenação transitada em julgado**, então a NEGATIVA dela não
     *    significa "sem processo criminal" — e isso vale também para a metade criminal da ESPECIAL.
     *
     * ⚠️ Não se deriva dos chips de peso 4 do card: lá convivem avisos de COMPRA ("esta certidão
     * contém a cível") com avisos de LEITURA, e repetir os primeiros no resultado seria ruído
     * depois de a decisão já ter sido tomada.
     *
     * @return list<string>
     */
    abstract protected function ressalvasDeLeitura(): array;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'tjdft_certidoes';
    }

    public function slug(): string
    {
        return 'tjdft-certidoes/emitir';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return (string) config('consultas.providers.tjdft_certidoes.url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! $this->ehPf($alvo) && $this->documento($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->ehPf($alvo)) {
            return 'A certidão do TJDFT ainda não foi provada para pessoa física — o tribunal atende '
                .'CPF, mas o fluxo exige conferir o primeiro nome na Receita e não foi exercido aqui.';
        }

        return 'O TJDFT identifica o consultado pelo CPF/CNPJ — indisponível neste alvo.';
    }

    /**
     * Estadual e sem mapa de comarca: para PJ não há o que declarar antes do débito. PF fica de
     * fora enquanto o ramo não for exercido, e isso o cliente lê ANTES de pagar, não no resultado.
     */
    public function foraDeCobertura(array $alvo): ?string
    {
        return $this->ehPf($alvo) ? $this->motivoIndisponivel($alvo) : null;
    }

    public function params(array $alvo): array
    {
        return [
            'tipo_certidao' => $this->tipoCertidao(),
            'documento' => $this->documento($alvo),
        ];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao TJDFT.',
            ]);
        }

        if ($status !== 'sucesso') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $this->recusa($raw),
            ]);
        }

        $dados = (array) ($raw['data'][0] ?? []);
        $divergencia = $this->divergencia($dados);

        if ($divergencia !== null) {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'status_consulta' => 'INDETERMINADO',
                'mensagem' => $divergencia,
                'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            ]);
        }

        $veredito = (string) ($dados['veredito'] ?? '');

        return $this->bloco([
            'status' => $this->statusDe($veredito),
            'nada_consta' => $dados['nada_consta'] ?? null,
            'certidao_codigo' => $dados['certidao_codigo'] ?? null,
            'certidao_codigo_conferencia' => $dados['certidao_codigo_conferencia'] ?? null,
            'emissao_data' => $dados['emissao_data'] ?? null,
            'data_validade' => $this->validade($dados),
            'quantidade_processos' => $dados['quantidade_processos'] ?? null,
            'comprovante' => null,
            'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            'mensagem' => $this->mensagem($veredito, $dados),
        ]);
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /** Veredito do documento → vocabulário do `CertidaoBadge` (ver ⚠️ no docblock da classe). */
    private function statusDe(string $veredito): string
    {
        return match ($veredito) {
            CertidaoTjdftDocumento::NEGATIVA => 'Negativa',
            CertidaoTjdftDocumento::POSITIVA => 'Positiva',
            CertidaoTjdftDocumento::POSITIVA_EFEITOS_NEGATIVOS => 'Positiva com efeitos de negativa',
            default => 'INDETERMINADO',
        };
    }

    /** O que o card diz, por veredito — e a ressalva de polo, que vale nos três. */
    private function mensagem(string $veredito, array $dados): string
    {
        $quantos = (int) ($dados['quantidade_processos'] ?? 0);
        $reaproveitada = ($dados['reaproveitada'] ?? false) === true;
        $emissao = trim((string) ($dados['emissao_data'] ?? ''));

        $texto = match ($veredito) {
            CertidaoTjdftDocumento::NEGATIVA => 'O TJDFT certificou que NADA CONSTA de distribuição de '
                .$this->objeto().' contra a parte, na 1ª e na 2ª instâncias do Distrito Federal.',
            CertidaoTjdftDocumento::POSITIVA => 'O TJDFT certificou que CONSTA distribuição de '
                .$this->objeto().' contra a parte'
                .($quantos > 0 ? ", em {$quantos} processo".($quantos > 1 ? 's' : '') : '')
                .'. Cada processo está listado no documento anexo, com classe, número CNJ, vara e data.',
            CertidaoTjdftDocumento::POSITIVA_EFEITOS_NEGATIVOS => 'O TJDFT emitiu certidão POSITIVA '
                .'COM EFEITOS NEGATIVOS: consta distribuição de '.$this->objeto()
                .($quantos > 0 ? " ({$quantos} processo".($quantos > 1 ? 's' : '').')' : '')
                .', mas sem o efeito de impedir — é o documento que o tribunal emite quando o que '
                .'consta não obsta. Vale como certidão para o art. 69, II da Lei 14.133/2021.',
            default => 'O TJDFT entregou o documento, mas o título não pôde ser lido. Leia o documento anexo.',
        };

        // 🔴 As ressalvas valem nos TRÊS desfechos — são as que mais mudam a leitura da NEGATIVA.
        // Quem não declara nenhuma não ganha uma inventada.
        foreach ($this->ressalvasDeLeitura() as $ressalva) {
            $texto .= ' '.$ressalva;
        }

        // O acervo do tribunal é compartilhado: uma certidão vigente pedida por terceiro é
        // devolvida em vez de ser reemitida, e aí a DATA é o que diz o quanto ela está fresca.
        //
        // 🔴 O aviso só sai quando o documento é de OUTRO DIA. O primeiro e2e real (2026-09-15)
        // mostrou-o numa certidão emitida no mesmo minuto — "processos distribuídos depois dessa
        // data não constam dele" sobre um documento de hoje é ruído que faz duvidar de uma
        // certidão fresca, e ruído assim é como um aviso verdadeiro deixa de ser lido.
        if ($reaproveitada && $this->deOutroDia($emissao)) {
            $texto .= " ⚠️ Documento vigente já emitido pelo TJDFT em {$emissao} e reaproveitado pelo "
                .'próprio tribunal — processos distribuídos depois dessa data não constam dele.';
        }

        return $texto;
    }

    /**
     * A certidão foi emitida em dia ANTERIOR a hoje?
     *
     * Hoje é o dia de Brasília (`HoraBr::FUSO`), não o UTC do Laravel: perto da meia-noite o UTC já
     * virou e o tribunal ainda não — e o aviso apareceria sobre um documento do próprio dia
     * ([[project-hora-exibicao-horabr]]).
     */
    private function deOutroDia(string $emissao): bool
    {
        $data = DataBr::parse($emissao);

        return $data !== null
            && $data->toDateString() < Carbon::now(HoraBr::FUSO)->toDateString();
    }

    /**
     * O recado da origem, mais o que ele NÃO quer dizer.
     *
     * A segunda parte já vem escrita do provider (que sabe qual dos desfechos ocorreu); aqui só se
     * garante que nunca sai vazio. Nenhum não-sucesso desta fonte vira veredito: "em análise" e
     * "não identificado na Receita" são passos de fila, não ausência nem existência de processo.
     */
    private function recusa(array $raw): string
    {
        $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

        return $recado !== ''
            ? $recado
            : 'O TJDFT não emitiu a certidão. Isso não diz nada sobre existirem processos contra a parte. Nada foi cobrado.';
    }

    /** Emissão + os dias que o DOCUMENTO declara (o TJDFT imprime 30); null quando não declara. */
    private function validade(array $dados): ?string
    {
        $dias = $dados['validade_dias'] ?? null;
        $emissao = DataBr::parse((string) ($dados['emissao_data'] ?? ''));

        return is_numeric($dias) && $emissao !== null
            ? $emissao->addDays((int) $dias)->format('d/m/Y')
            : null;
    }

    /** O que desautoriza ler o documento como veredito deste produto, ou null quando confere. */
    private function divergencia(array $dados): ?string
    {
        $natureza = trim((string) ($dados['natureza'] ?? ''));

        if ($natureza === '' || ($dados['veredito'] ?? null) === null) {
            return 'O TJDFT entregou um documento cujo título não pôde ser lido. Ele não é apresentado '
                .'como resultado, e nada foi cobrado.';
        }

        if (preg_match($this->natureza(), $natureza) !== 1) {
            return 'O TJDFT devolveu um documento de outra natureza. Ele não vale como a certidão '
                .'pedida, e por isso não é apresentado como resultado.';
        }

        $naCertidao = trim((string) ($dados['documento_certidao'] ?? ''));
        $consultado = trim((string) ($dados['documento_consultado'] ?? ''));

        return $naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado
            ? 'O TJDFT devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.'
            : null;
    }

    private function ehPf(array $alvo): bool
    {
        $documento = $this->documento($alvo);

        return $documento !== ''
            ? Documento::ehCpf($documento)
            : strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF';
    }

    private function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
