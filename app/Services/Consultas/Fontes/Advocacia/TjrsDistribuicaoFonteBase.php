<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Tjrs\EstadoCivilTjrs;
use App\Services\Consultas\Tjrs\NacionalidadeTjrs;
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
 * PF medida em 2026-09-21: onze documentos emitidos com qualificação completa. Os sete cíveis
 * aceitam PF/PJ; folha corrida, criminal e as duas LC 135/2010 aceitam somente PF. Requisitos em
 * `requisitosPf()`; as de 2º grau conferem identidade pelo RG e têm finalidade própria, conforme
 * `TjrsInelegibilidadeFonteBase`. Contrato: docs/verticais/advocacia/certidoes-distribuicao-tjrs.md.
 */
abstract class TjrsDistribuicaoFonteBase implements Fonte, FonteCoberturaAlvo, FonteDocumentoVigente
{
    /** `value` do `<select id="tipoDocumento">` de `www.tjrs.jus.br/proc/alvara/`. */
    abstract protected function tipoDocumento(): string;

    /** Regex da natureza que o CORPO do PDF declara — o título dos documentos é o mesmo. */
    abstract protected function natureza(): string;

    /** Como o card fala do que esta certidão pesquisa, em português. */
    abstract protected function objeto(): string;

    /**
     * O que o CORPO do documento diz ter pesquisado, na forma em que ele diz.
     *
     * 🔴 Existe porque a orfanológica não fala em "distribuição": ela certifica que "não consta
     * feito orfanológico em tramitação". Compor a frase sempre com "distribuição de" fazia o
     * resultado prometer uma coisa que o PDF anexo não diz — e o cliente lê os dois lado a lado.
     */
    protected function frasePesquisada(): string
    {
        return 'distribuição de '.$this->objeto();
    }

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
        return ['PF', 'PJ'];
    }

    /**
     * Campos do alvo que a ORIGEM cobra para pessoa física — medidos em 2026-09-21, um a um.
     *
     * 🔴 São estes QUATRO, e a medição custou três rodadas: com nome + CPF + endereço os 12
     * documentos recusaram; somando sexo, nascimento, nacionalidade, estado civil e UF do RG, os 12
     * recusaram de novo; com **RG + órgão expedidor + nome da mãe + nascimento**, onze emitiram.
     *
     * ⚠️ `nacionalidade` e `estado_civil` NÃO entram aqui: a origem emite sem eles (medido). Eles
     * viajam quando o cadastro os tem, porque saem impressos — sem eles o documento fica com a
     * lacuna em branco, que é honesto; com um default seria uma afirmação falsa.
     *
     * @return list<string>
     */
    protected function requisitosPf(): array
    {
        return ['rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'];
    }

    /** A frase do resultado quando a certidão volta negativa. */
    protected function mensagemNegativa(): string
    {
        return 'O TJRS certificou que não consta '.$this->frasePesquisada().' em tramitação '
            .'contra a parte, em todas as comarcas do estado, até a data e hora da emissão.';
    }

    public function pronta(): bool
    {
        return (string) config('consultas.providers.tjrs_certidoes.url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! in_array($this->ehPf($alvo) ? 'PF' : 'PJ', $this->aceitaPessoa(), true)
            ? false
            : $this->faltando($alvo) === [];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (! in_array($this->ehPf($alvo) ? 'PF' : 'PJ', $this->aceitaPessoa(), true)) {
            return $this->ehPf($alvo)
                ? 'Esta certidão do TJRS é de pessoa jurídica.'
                : 'Este documento do TJRS só é emitido para pessoa física — o formulário do tribunal '
                    .'não publica campo de CNPJ nele, e o pedido por CNPJ é recusado na origem.';
        }

        $faltando = $this->faltando($alvo);

        if ($faltando === []) {
            return 'Certidão não solicitada ao TJRS.';
        }

        // `nome` e `endereco` não são requisitos PF — não têm rótulo em `rotulos_campos`, e sem
        // nome próprio a mensagem devolveria a chave crua ("endereco"), que não aparece em tela
        // nenhuma. Os campos do ramo PF seguem lendo o mapa, que é o que a tela usa.
        $rotulos = ['nome' => 'a razão social ou o nome completo', 'endereco' => 'o endereço']
            + (array) config('advocacia.rotulos_campos', []);
        $nomes = array_map(fn (string $c): string => (string) ($rotulos[$c] ?? $c), $faltando);

        return 'O requerimento do TJRS exige '.implode(', ', $nomes).' — indisponível no cadastro '
            .($this->ehPf($alvo) ? 'deste CPF.' : 'deste CNPJ.');
    }

    /**
     * Estadual: o que trava é dado que falta no alvo, e o cliente precisa ler isso ANTES de pagar.
     */
    public function foraDeCobertura(array $alvo): ?string
    {
        return $this->aplicavelPara($alvo) ? null : $this->motivoIndisponivel($alvo);
    }

    /**
     * O que falta no alvo para o requerimento sair, em ordem de leitura.
     *
     * @return list<string>
     */
    private function faltando(array $alvo): array
    {
        $faltando = [];

        if ($this->nome($alvo) === '') {
            $faltando[] = 'nome';
        }

        // 🔴 Endereço é exigido só de PJ. A origem NÃO o cobra (medido em 2026-09-21: os sete de
        // 1º grau emitiram para um CPF sem endereço nenhum, e o documento sai com a lacuna), e
        // exigi-lo de PF esconderia a fonte de quase todo CPF — endereço de pessoa física
        // raramente está no cadastro. Para PJ ele vem sempre da Receita, então continua exigido.
        if (! $this->ehPf($alvo)) {
            if ($this->endereco($alvo) === '') {
                $faltando[] = 'endereco';
            }

            return $faltando;
        }

        foreach ($this->requisitosPf() as $campo) {
            if (trim((string) ($alvo[$campo] ?? '')) === '') {
                $faltando[] = $campo;
            }
        }

        return $faltando;
    }

    public function params(array $alvo): array
    {
        $pf = $this->ehPf($alvo);

        $params = [
            'tipo_documento' => $this->tipoDocumento(),
            'tipo_pessoa' => $pf ? 'PF' : 'PJ',
            'documento' => $this->documento($alvo),
            // 🔴 Exato, com pontuação: é a chave da pesquisa (ver docblock da classe).
            'nome' => $this->nome($alvo),
            'endereco' => $this->endereco($alvo),
        ];

        // ⚠️ `$params` PRIMEIRO — o `+` de array não sobrescreve chave existente.
        return $pf ? $params + $this->paramsPf($alvo) : $params;
    }

    /**
     * Os campos que só o ramo PF do formulário tem.
     *
     * Vazio é OMITIDO, nunca preenchido com default: tudo aqui sai IMPRESSO no documento, e
     * default é afirmação falsa sobre uma pessoa — ver `EstadoCivilTjrs` e `NacionalidadeTjrs`.
     *
     * @return array<string, string>
     */
    private function paramsPf(array $alvo): array
    {
        $nascimento = DataBr::parse(trim((string) ($alvo['birthdate'] ?? $alvo['data_nascimento'] ?? '')));
        $genero = strtoupper(mb_substr(trim((string) ($alvo['genero'] ?? '')), 0, 1));

        return array_filter([
            'sexo' => in_array($genero, ['M', 'F'], true) ? $genero : '',
            'nome_mae' => trim((string) ($alvo['nome_mae'] ?? '')),
            'nome_pai' => trim((string) ($alvo['nome_pai'] ?? '')),
            'data_nascimento' => $nascimento?->format('d/m/Y') ?? '',
            'rg' => trim((string) ($alvo['rg'] ?? '')),
            'orgao_expedidor' => trim((string) ($alvo['orgao_expedidor'] ?? '')),
            'uf_rg' => strtoupper(trim((string) ($alvo['uf_rg'] ?? ''))),
            'nacionalidade' => NacionalidadeTjrs::codigo((string) ($alvo['nacionalidade'] ?? '')),
            'estado_civil' => EstadoCivilTjrs::codigo((string) ($alvo['estado_civil'] ?? '')),
        ], fn (string $v): bool => $v !== '');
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
                ? $this->mensagemNegativa()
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

        if ($naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado) {
            return 'O TJRS devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.';
        }

        // 🔴 Os dois de 2º grau (LC 135/2010) NÃO imprimem CPF — a conferência acima não tem o que
        // comparar neles, e são justamente os que mais precisam dela: o cível de 2º grau devolve o
        // nome que o CADASTRO DO TRIBUNAL tem, não o que enviamos (medido em 2026-09-21: mandamos
        // "FELIPE DEVECCHI DAIGE" e voltou "FELIPE DEVECCHI MOSER"). Sobra o RG como âncora.
        $rgCertidao = trim((string) ($dados['rg_certidao'] ?? ''));
        $rgConsultado = trim((string) ($dados['rg_consultado'] ?? ''));

        return $rgCertidao !== '' && $rgConsultado !== '' && $rgCertidao !== $rgConsultado
            ? 'O TJRS devolveu uma certidão em nome de outro RG. Ela não é apresentada como resultado.'
            : null;
    }

    /** A razão social como o cadastro a tem — sem saneamento, de propósito. */
    private function nome(array $alvo): string
    {
        $bruto = trim((string) ($alvo['razao_social'] ?? '')) !== ''
            ? (string) $alvo['razao_social']
            : (string) ($alvo['nome'] ?? '');

        return trim((string) preg_replace('/\s+/u', ' ', $bruto));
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
