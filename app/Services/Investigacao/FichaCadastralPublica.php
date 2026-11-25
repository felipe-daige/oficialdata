<?php

namespace App\Services\Investigacao;

use App\Services\Publico\ConsultaCnpjPublicaService;
use App\Support\DataBr;
use App\Support\Documento;

/**
 * Ficha cadastral gratuita usada pelo canvas para empresas que nasceram de uma hipótese.
 *
 * O dump societário local prova que máscara + nome aparecem vinculados a uma raiz de CNPJ; a
 * projeção separada de `Estabelecimentos*.zip` guarda somente contatos. Razão social, capital e
 * situação continuam vindo desta consulta pública cacheada (12 h), sem criar `Participante`,
 * `ConsultaResultado` ou um segundo caminho de cobrança.
 */
class FichaCadastralPublica
{
    public function __construct(private readonly ConsultaCnpjPublicaService $consulta) {}

    /** @return array{status:string, cnpj:string, dados:array, consultado_em:?string, do_cache:bool} */
    public function consultar(string $cnpj): array
    {
        return $this->consulta->consultar($cnpj);
    }

    /** Permite ao lote distinguir leitura local de uma nova ida síncrona à origem. */
    public function emCache(string $cnpj): bool
    {
        return $this->consulta->emCache($cnpj);
    }

    /**
     * Faz no máximo `$limite` NOVAS chamadas, TODAS em paralelo. Fichas já cacheadas são todas
     * reaproveitadas: elas não usam rede e não podem fazer as mesmas oito primeiras empresas
     * monopolizarem o teto em toda recarga. A origem é gratuita, mas a rede síncrona continua
     * limitada para um nó profissional com centenas de vínculos não travar o canvas.
     *
     * O paralelismo mora em `ConsultaCnpjPublicaService::consultarMuitas`, junto do cache: em
     * série, o teto de 8 idas era o tempo de abertura da tela (medido em 2026-08-29: ~5 s num
     * quadro de 120 nós), e o `has`+`get` por CNPJ contra o cache `database` era um terço das
     * queries da montagem.
     *
     * @param  list<string>  $cnpjs
     * @param  int  $limite  orçamento de chamadas NOVAS, decrementado pelo que este lote gastar
     * @return array<string, array<string,mixed>> dados cadastrais por CNPJ
     */
    public function consultarMuitas(array $cnpjs, int &$limite): array
    {
        $fichas = [];

        foreach ($this->respostasDeMuitas($cnpjs, $limite) as $cnpj => $resposta) {
            if (($resposta['status'] ?? null) === 'sucesso' && is_array($resposta['dados'] ?? null)) {
                $fichas[$cnpj] = $resposta['dados'];
            }
        }

        return $fichas;
    }

    /**
     * O lote COM o status de cada CNPJ (`sucesso`, `nao_encontrado`, `indisponivel`), para quem
     * precisa distinguir "a Receita não conhece" de "a origem não respondeu" — `consultarMuitas`
     * devolve só as fichas e perde essa diferença. Mesmo orçamento de idas novas.
     *
     * @param  list<string>  $cnpjs
     * @return array<string, array{status:string, cnpj:string, dados:array, consultado_em:?string, do_cache:bool}>
     */
    public function respostasDeMuitas(array $cnpjs, int &$limite): array
    {
        $limite = max(0, $limite);

        return isset($this->consulta)
            ? $this->consulta->consultarMuitas($cnpjs, $limite)
            : $this->umaAUma($cnpjs, $limite);
    }

    /**
     * O mesmo lote sem transporte em bloco: uma ida por ficha, pelo caminho de `consultar()`.
     *
     * Quem chega aqui é uma subclasse que trocou o transporte e não tem o serviço interno — o
     * dublê de teste é o caso real. Sem esta saída, herdar de `FichaCadastralPublica` para
     * substituir `consultar()` (o que três suítes já faziam) passaria a estourar
     * "must not be accessed before initialization" no lote, e a armadilha voltaria a cada
     * dublê novo.
     *
     * @param  list<string>  $cnpjs
     * @return array<string, array{status:string, cnpj:string, dados:array, consultado_em:?string, do_cache:bool}>
     */
    private function umaAUma(array $cnpjs, int &$limite): array
    {
        $respostas = [];

        foreach ($cnpjs as $bruto) {
            $cnpj = Documento::normalizar((string) $bruto) ?? '';

            if ($cnpj === '') {
                continue;
            }

            $emCache = $this->emCache($cnpj);

            if (! $emCache && $limite <= 0) {
                continue;
            }

            if (! $emCache) {
                $limite--;
            }

            $respostas[$cnpj] = $this->consultar($cnpj);
        }

        return $respostas;
    }

    /** @return array<string,mixed> */
    public function paraGrafo(array $dados): array
    {
        $endereco = is_array($dados['endereco'] ?? null) ? $dados['endereco'] : [];
        $sintegra = is_array($dados['sintegra'] ?? null) ? $dados['sintegra'] : [];
        $cnae = collect((array) ($dados['cnaes'] ?? []))
            ->first(fn ($item) => is_array($item) && (bool) ($item['principal'] ?? false));

        return [
            'razao_social' => $dados['razao_social'] ?? null,
            'nome_fantasia' => $dados['nome_fantasia'] ?? null,
            'situacao_cadastral' => $dados['situacao_cadastral'] ?? null,
            'natureza_juridica' => $dados['natureza_juridica'] ?? null,
            'porte' => $dados['porte'] ?? null,
            'capital_social' => $dados['capital_social'] ?? null,
            'data_inicio_atividade' => $dados['data_inicio_atividade'] ?? null,
            'cnae_principal' => is_array($cnae)
                ? implode(' - ', array_filter([(string) ($cnae['codigo'] ?? ''), (string) ($cnae['descricao'] ?? '')]))
                : null,
            'municipio' => $endereco['municipio'] ?? null,
            'uf' => $endereco['uf'] ?? null,
            'telefone_1' => $dados['telefone_1'] ?? null,
            'telefone_2' => $dados['telefone_2'] ?? null,
            'email' => $dados['email'] ?? null,
            'endereco' => $this->endereco($endereco),
            // As partes cruas seguem junto do texto montado porque a prévia de mapa precisa
            // geocodificar, e desmontar de volta a linha "logradouro, nº, bairro — cidade/UF — CEP"
            // com regex erraria em toda complementação fora do padrão. Não é exibido: quem desenha
            // a linha do card continua usando `endereco`.
            'endereco_partes' => $endereco !== [] ? $endereco : null,
            // SINTEGRA é fonte paga e não faz parte da ficha pública. Estes campos só aparecem
            // quando `paraGrafo()` recebe um resultado já persistido; nunca provocam nova chamada.
            'inscricao_estadual' => $sintegra['inscricao_estadual']
                ?? data_get($dados, 'jucesp_completa.identificadores.inscricao_estadual')
                ?? data_get($dados, 'jucesp_ficha.identificadores.inscricao_estadual'),
            'situacao_inscricao_estadual' => $sintegra['situacao'] ?? null,
            'uf_inscricao_estadual' => $sintegra['uf'] ?? null,
        ];
    }

    /** @return array{status:string, origem:string, consultado_em:?string, itens:list<array{label:string,valor:string}>, observacao:?string} */
    public function paraDossie(array $resposta): array
    {
        $status = (string) ($resposta['status'] ?? 'indisponivel');
        $dados = is_array($resposta['dados'] ?? null) ? $resposta['dados'] : [];

        if ($status !== 'sucesso') {
            return [
                'status' => $status,
                'origem' => 'Receita Federal via Minha Receita',
                'consultado_em' => $resposta['consultado_em'] ?? null,
                'itens' => [],
                'observacao' => null,
            ];
        }

        $ficha = $this->paraGrafo($dados);
        $natureza = mb_strtolower(trim((string) ($ficha['natureza_juridica'] ?? '')));
        $qsaVazio = array_key_exists('qsa', $dados) && (array) $dados['qsa'] === [];
        $capital = $ficha['capital_social'];
        $capitalFormatado = is_numeric($capital)
            ? 'R$ '.number_format((float) $capital, 2, ',', '.')
            : (is_string($capital) ? trim($capital) : '');

        $itens = [
            ['label' => 'Razão social', 'valor' => $ficha['razao_social']],
            ['label' => 'Nome fantasia', 'valor' => $ficha['nome_fantasia']],
            ['label' => 'Situação cadastral', 'valor' => $ficha['situacao_cadastral']],
            ['label' => 'Natureza jurídica', 'valor' => $ficha['natureza_juridica']],
            ['label' => 'Porte', 'valor' => $ficha['porte']],
            ['label' => 'Capital social', 'valor' => $capitalFormatado],
            // A Minha Receita publica ISO (`2011-03-14`); a ficha do drawer é lida em pt-BR.
            ['label' => 'Início da atividade', 'valor' => DataBr::formatar($ficha['data_inicio_atividade'])],
            ['label' => 'CNAE principal', 'valor' => $ficha['cnae_principal']],
            ['label' => 'Telefone', 'valor' => $ficha['telefone_1']],
            ['label' => 'Telefone alternativo', 'valor' => $ficha['telefone_2']],
            ['label' => 'E-mail', 'valor' => $ficha['email']],
            ['label' => 'Endereço', 'valor' => $ficha['endereco']],
        ];

        return [
            'status' => 'sucesso',
            'origem' => 'Receita Federal via Minha Receita',
            'consultado_em' => $resposta['consultado_em'] ?? null,
            'itens' => array_values(array_map(
                static fn (array $item) => ['label' => $item['label'], 'valor' => (string) $item['valor']],
                array_filter($itens, static fn (array $item) => $item['valor'] !== null && $item['valor'] !== ''),
            )),
            'observacao' => $qsaVazio && str_contains($natureza, 'exterior')
                ? 'A empresa possui cadastro ativo no Brasil, mas os dados dos seus proprietários no exterior não estão disponíveis nesta consulta. Ainda podemos localizar empresas brasileiras das quais ela participa pela opção “Em que empresas é sócio”.'
                : null,
        ];
    }

    /** @param array<string,mixed> $endereco */
    private function endereco(array $endereco): ?string
    {
        $logradouro = trim(implode(' ', array_filter([
            $endereco['tipo_logradouro'] ?? null,
            $endereco['logradouro'] ?? null,
        ])));
        $linha = implode(', ', array_filter([
            $logradouro !== '' ? $logradouro : null,
            $endereco['numero'] ?? null,
            $endereco['complemento'] ?? null,
            $endereco['bairro'] ?? null,
        ]));
        $cidade = implode('/', array_filter([$endereco['municipio'] ?? null, $endereco['uf'] ?? null]));
        $texto = implode(' · ', array_filter([$linha, $cidade, $endereco['cep'] ?? null]));

        return $texto !== '' ? $texto : null;
    }
}
