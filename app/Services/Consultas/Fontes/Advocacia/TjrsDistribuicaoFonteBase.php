<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Support\DataBr;
use App\Support\Documento;

/**
 * Certidões judiciais do TJRS pelo portal público — produto próprio, sem revenda por baixo.
 *
 * Medido em 2026-09-14 com certidões reais emitidas pelo portal: `www.tjrs.jus.br/proc/alvara/`
 * responde em três chamadas gratuitas, sem captcha, login ou certificado. O tribunal declara que
 * as certidões "abrangem informações de todas as Comarcas do Poder Judiciário Estadual", e o
 * formulário não tem campo de comarca — é ESTADUAL. Validade de 90 dias impressa no documento.
 *
 * 🔴 **A pesquisa é pelo NOME informado.** O CNPJ é impresso e não é chave de busca: um CNPJ
 * inexistente recebeu certidão negativa, e o próprio PDF avisa que os dados são "de livre
 * preenchimento (...) não sendo submetidas a processo de validação pelo sistema". Consequência de
 * desenho: a fonte manda a razão social EXATA do cadastro, com pontuação — o `.alfa` que recusa
 * pontos é validação do JavaScript da tela, e sanear o nome trocaria a chave da pesquisa por
 * outra, que é como se fabrica um falso "nada consta".
 *
 * 🔴 **Só a NEGATIVA sai pela internet, e a recusa não é veredito.** Quando o tribunal responde
 * *"O documento solicitado não pode ser fornecido por meio eletrônico"*, o texto é idêntico para
 * quem tem processo e para quem tem homônimo — ele mesmo cita "possível homonímia ou duplicidade
 * de registros". O provider devolve `fatal` (o valor volta) e aqui o bloco explica o desfecho sem
 * acusar ninguém. Vender "consta processo" daqui exige a prova do §5 de
 * `docs/verticais/advocacia/certidoes-distribuicao-nacional.md`, que ainda não existe.
 *
 * ⚠️ **PF existe na origem e NÃO foi exercida** (o formulário tem sexo, filiação, nascimento,
 * nacionalidade, estado civil e RG/órgão/UF). `aceitaPessoa()` devolver só PJ é recorte NOSSO —
 * [[feedback-aceitapessoa-mais-estreito-que-a-origem]].
 */
abstract class TjrsDistribuicaoFonteBase implements Fonte, FonteCoberturaAlvo, FonteDocumentoVigente
{
    /** `value` do `<select id="tipoDocumento">` de `www.tjrs.jus.br/proc/alvara/`. */
    abstract protected function tipoDocumento(): string;

    /** Regex da natureza que o CORPO do PDF declara — o título dos documentos é o mesmo. */
    abstract protected function natureza(): string;

    /** Como o card fala do que esta certidão pesquisa, em português. */
    abstract protected function objeto(): string;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'tjrs_certidoes';
    }

    public function slug(): string
    {
        return 'tjrs-certidoes/emitir';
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
        return (string) config('consultas.providers.tjrs_certidoes.url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! $this->ehPf($alvo)
            && $this->nome($alvo) !== ''
            && $this->endereco($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->ehPf($alvo)) {
            return 'A certidão do TJRS ainda não foi provada para pessoa física — o formulário do '
                .'tribunal tem o ramo, mas ele não foi exercido.';
        }

        return $this->nome($alvo) === ''
            ? 'O TJRS pesquisa pela razão social do consultado — indisponível no cadastro deste CNPJ.'
            : 'O TJRS exige o endereço do consultado no requerimento — indisponível no cadastro deste CNPJ.';
    }

    /**
     * Estadual: para PJ não há o que declarar antes do débito. PF fica de fora enquanto o ramo
     * não for exercido, e isso o cliente precisa ler ANTES de pagar, não no resultado.
     */
    public function foraDeCobertura(array $alvo): ?string
    {
        return $this->ehPf($alvo) ? $this->motivoIndisponivel($alvo) : null;
    }

    public function params(array $alvo): array
    {
        return [
            'tipo_documento' => $this->tipoDocumento(),
            'tipo_pessoa' => 'PJ',
            'documento' => $this->documento($alvo),
            // 🔴 Exato, com pontuação: é a chave da pesquisa (ver docblock da classe).
            'nome' => $this->nome($alvo),
            'endereco' => $this->endereco($alvo),
        ];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao TJRS.',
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
        $negativa = $divergencia === null && ($dados['nada_consta'] ?? null) === true;

        return $this->bloco([
            'status' => $negativa ? 'Negativa' : 'INDETERMINADO',
            'nada_consta' => $negativa,
            'certidao_codigo' => $dados['certidao_codigo'] ?? null,
            'emissao_data' => $dados['emissao_data'] ?? null,
            'data_validade' => $this->validade($dados),
            'comprovante' => null,
            'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            'mensagem' => $divergencia ?? ($negativa
                ? 'O TJRS certificou que não consta distribuição de '.$this->objeto().' em tramitação '
                    .'contra a parte, em todas as comarcas do estado, até a data e hora da emissão.'
                : 'O TJRS entregou o documento, mas o texto não confirma a negativa. Leia o documento anexo.'),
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

    /**
     * O recado do tribunal, mais o que ele NÃO quer dizer.
     *
     * 🔴 A segunda frase é o produto desta fonte tanto quanto a certidão: sem ela o cliente lê
     * "não pode ser fornecido" e conclui que o alvo tem processo — que é exatamente a leitura que
     * a origem não autoriza.
     */
    private function recusa(array $raw): string
    {
        $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

        return ($recado !== '' ? $recado.' ' : 'O TJRS não emitiu a certidão. ')
            .'🔴 Isso NÃO significa que exista processo contra a parte: o tribunal recusa a emissão '
            .'pela internet também por homonímia e por registro cadastral incompleto, e o aviso é o '
            .'mesmo nos dois casos. A certidão pode ser pedida no Foro. Nada foi cobrado.';
    }

    /** Emissão + os dias que o DOCUMENTO declara (o TJRS imprime 90); null quando não declara. */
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

        if ($natureza !== '' && preg_match($this->natureza(), $natureza) !== 1) {
            return "O TJRS devolveu um documento de outra natureza ({$natureza}). Ele não vale como a "
                .'certidão pedida, e por isso não é apresentado como resultado.';
        }

        $naCertidao = trim((string) ($dados['documento_certidao'] ?? ''));
        $consultado = trim((string) ($dados['documento_consultado'] ?? ''));

        return $naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado
            ? 'O TJRS devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.'
            : null;
    }

    /** A razão social como o cadastro a tem — sem saneamento, de propósito. */
    private function nome(array $alvo): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) ($alvo['razao_social'] ?? '')));
    }

    /** Logradouro + número, do cadastro da RFB. O formulário exige o campo preenchido. */
    private function endereco(array $alvo): string
    {
        $endereco = trim(((string) ($alvo['logradouro'] ?? '')).' '.((string) ($alvo['numero_endereco'] ?? '')));

        return trim((string) preg_replace('/\s+/u', ' ', $endereco));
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
