<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Publico\ConsultaCnpjPublicaService;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Cpf;
use App\Support\Documento;
use Illuminate\Support\Facades\Cache;

/**
 * Participação societária pelo dump da RFB — **nacional, e sem custo marginal**.
 *
 * A pergunta é a inversa do cartão CNPJ: em que empresas este CPF/CNPJ é sócio? Nenhuma origem
 * gratuita responde isso, e a paga (Direct Data, `vinculos_societarios`) cobra R$ 1,84 por alvo.
 * Os dados abertos da Receita respondem de graça, uma vez por mês, para o Brasil inteiro — o
 * trabalho é carregar 28 milhões de linhas aqui dentro (`rfb:socios-sync`) e o resultado é a única
 * classe de bem do kit que não depende de terceiro nenhum.
 *
 * ## Três limites, todos declarados na tela
 *
 * 1. **CPF mascarado.** A origem publica `***342537**`. O casamento é máscara + nome completo, e
 *    sai como `INDICIO` — nunca `CONFIRMADO`. Sem o nome, a fonte se declara INDISPONÍVEL em vez
 *    de devolver as dezenas de pessoas que compartilham a máscara.
 * 2. **Frescor mensal.** Entre a publicação e a movimentação real há ~40 dias. Alvo em litígio
 *    recente é justamente o caso em que o `dataFim` da Direct Data vale os R$ 3,00 — as duas
 *    coexistem de propósito (§11.4).
 * 3. **Saída por diferença.** O arquivo não tem data de saída; ela sai do diff entre snapshots, com
 *    resolução mensal. `saida_detectada_em` é o mês em que a linha sumiu.
 *
 * Spec: docs/produtos/busca-de-bens/estado-atual.md §11.4
 */
class ParticipacaoSocietariaFonte implements Fonte
{
    public function chave(): string
    {
        return 'participacao_societaria';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'rfb_dump';
    }

    public function slug(): string
    {
        return '';
    }

    public function slugPara(array $alvo): string
    {
        return '';
    }

    public function params(array $alvo): array
    {
        return [
            'documento' => Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '')) ?? '',
            'nome' => trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? '')),
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.participacao_societaria', 0.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Pronta = a base está carregada.
     *
     * O cache de 5 minutos existe porque `pronta()` é chamado no catálogo, na montagem do kit e no
     * job — uma ida ao banco por chamada transformaria a listagem de 80 fontes em 80 queries. E a
     * resposta só muda uma vez por mês.
     */
    public function pronta(): bool
    {
        return Cache::remember('rfb:socios:disponivel', 300, fn () => app(ParticipacaoSocietaria::class)->disponivel());
    }

    /**
     * PF sem nome não roda — e não cobra.
     *
     * É o mesmo desenho do `bcb_valores_receber` com a data de nascimento: quando o dado que a
     * fonte exige não está no cadastro, ela se declara indisponível ANTES do clique, em vez de
     * devolver lixo pago. Aqui o lixo seria pior que vazio: seriam as outras pessoas que dividem a
     * máscara do CPF com o alvo.
     */
    public function aplicavelPara(array $alvo): bool
    {
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '')) ?? '';

        if (strlen($documento) === 14) {
            return true;
        }

        return Cpf::valido($documento) && trim((string) ($alvo['nome'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A busca societária por CPF exige o nome completo do alvo: a Receita publica o CPF do '
            .'sócio mascarado, e sem o nome o resultado seriam dezenas de pessoas diferentes.';
    }

    /**
     * @param  array<string,mixed>  $raw  o que o `RfbDumpProvider` devolveu
     * @return array<string,mixed>
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return [];
        }

        $ativas = is_array($raw['ativas'] ?? null) ? $raw['ativas'] : [];
        $encerradas = is_array($raw['encerradas'] ?? null) ? $raw['encerradas'] : [];
        $total = count($ativas) + count($encerradas);

        // 🔴 O teto de enriquecimento é UM, compartilhado pelas duas listas. Enquanto cada chamada
        // tinha o seu, um alvo com 8 ativas e 8 encerradas fazia 16 requisições HTTP dentro do job
        // com `RFB_ENRIQUECIMENTO_MAX=8` — o dobro do que a config autoriza. A ativa vem primeiro
        // porque é patrimônio de hoje; a encerrada é história e pode ficar sem a ficha.
        $orcamento = max(0, (int) config('rfb.enriquecimento_max', 8));
        $ativas = $this->comRazaoSocial($ativas, $orcamento);
        $encerradas = $this->comRazaoSocial($encerradas, $orcamento);

        return $this->bloco([
            'status' => $total === 0 ? 'Negativa' : 'Positiva',
            'nada_consta' => $total === 0,
            'total_registros' => $total,
            'total_ativas' => count($ativas),
            'total_encerradas' => count($encerradas),
            'competencia' => $raw['competencia'] ?? null,
            'confianca' => $raw['confianca'] ?? 'INDICIO',
            'participacoes' => $ativas,
            'encerradas' => $encerradas,
            // Quantas empresas ganharam a ficha da minhareceita, e quantas ficaram só com o CNPJ.
            // Vai para a tela e para o PDF: linha magra é teto de orçamento, não empresa fantasma.
            'detalhadas' => $this->contarDetalhadas($ativas) + $this->contarDetalhadas($encerradas),
            'mensagem' => $this->mensagem(count($ativas), count($encerradas), $raw['competencia'] ?? null),
        ]);
    }

    /**
     * Envelope canônico de bloco: a persistência faz `array_merge` na RAIZ de `resultado_dados`
     * (`PersistenciaCnpj::gravar`), e o presenter procura o payload em `resultado_dados[chave]`.
     * Sem o envelope o payload espalha na raiz (`status`, `mensagem`, `competencia`...), o bloco
     * sai como "Não consultada" mesmo com o dado gravado, e `chavesPersistidas()` passa a tratar
     * cada campo solto como se fosse uma fonte. Mesmo helper de `PesquisaPreviaBensFonte`.
     *
     * @param  array<string,mixed>  $dados
     * @return array<string,mixed>
     */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => $dados,
            'consultas_realizadas' => [$this->chave()],
        ];
    }

    /**
     * O dump só traz a RAIZ do CNPJ e nenhum nome de empresa — razão social e situação cadastral
     * moram no arquivo de estabelecimentos, que tem 5,3 GB e não é importado.
     *
     * Elas vêm da minhareceita, que é grátis, tem cache de 12 h compartilhado com a página pública
     * `/consulta` e responde o caminho direto (CNPJ → dados) que o dump justamente não faz. Uma
     * busca típica devolve 1 a 3 empresas (mediana medida: 1), então o custo real é uma ou duas
     * chamadas gratuitas, quase sempre já em cache.
     *
     * 🔴 **A chamada é a mesma; o que muda é quanto dela se aproveita.** Até 2026-08-20 saíam daqui
     * quatro campos, e dois deles (`uf`, `municipio`) vinham nulos SEMPRE: `CadastroFonte::normalizar`
     * grava endereço em `dados['endereco']`, não na raiz. O presenter tem rótulo para os dois, então
     * a coluna nascia vazia em toda consulta desde que a fonte existe. O resto da ficha — porte,
     * natureza jurídica, capital, CNAE, quadro societário — já vinha na MESMA resposta e era
     * descartado: dado grátis, já em mãos, que o cliente pagou a consulta para ver e não via.
     *
     * O teto existe para o alvo profissional de laranja — 372 participações foi o máximo medido em
     * 1/10 da base. Passou do teto, a linha fica só com o CNPJ: número sem nome é pior tela, mas
     * 372 chamadas HTTP dentro de um job é pior sistema. `detalhada` marca quem coube no orçamento,
     * para a tela distinguir "empresa sem ficha" de "não sobrou orçamento".
     *
     * @param  list<array<string,mixed>>  $linhas
     * @param  int  $orcamento  chamadas restantes, COMPARTILHADO entre ativas e encerradas
     * @return list<array<string,mixed>>
     */
    private function comRazaoSocial(array $linhas, int &$orcamento): array
    {
        $servico = app(ConsultaCnpjPublicaService::class);
        // Tolerância de falha, separada do orçamento. Queda da minhareceita gastando o teto faria a
        // primeira empresa consumir a cota das outras sete sem trazer nada — mas insistir empresa a
        // empresa numa origem morta é o outro extremo, e o alvo com 372 participações existe. Três
        // respostas ruins seguidas encerram o enriquecimento: quem caiu foi a origem, não o CNPJ.
        $falhasRestantes = 3;

        foreach ($linhas as $i => $linha) {
            if ($orcamento <= 0 || $falhasRestantes <= 0 || ! is_string($linha['cnpj'] ?? null)) {
                continue;
            }

            try {
                $ficha = $servico->consultar($linha['cnpj']);
            } catch (\Throwable) {
                $falhasRestantes--;

                continue;   // origem fora do ar não pode derrubar um achado que já é nosso
            }

            // `indisponivel` é a origem, `nao_encontrado` é o CNPJ. Só o segundo é resposta, e só
            // resposta consome orçamento.
            if (($ficha['status'] ?? null) === 'indisponivel') {
                $falhasRestantes--;

                continue;
            }

            $orcamento--;
            $falhasRestantes = 3;

            if (($ficha['status'] ?? null) !== 'sucesso') {
                continue;
            }

            $dados = is_array($ficha['dados'] ?? null) ? $ficha['dados'] : [];
            $endereco = is_array($dados['endereco'] ?? null) ? $dados['endereco'] : [];

            $linhas[$i] = $linha + array_filter([
                'razao_social' => $dados['razao_social'] ?? null,
                'nome_fantasia' => $dados['nome_fantasia'] ?? null,
                'situacao_cadastral' => $dados['situacao_cadastral'] ?? null,
                'data_situacao_cadastral' => $dados['data_situacao_cadastral'] ?? null,
                'natureza_juridica' => $dados['natureza_juridica'] ?? null,
                'porte' => $dados['porte'] ?? null,
                'capital_social' => $dados['capital_social'] ?? null,
                'data_inicio_atividade' => $dados['data_inicio_atividade'] ?? null,
                'matriz_filial' => $dados['matriz_filial'] ?? null,
                'cnae_principal' => $this->cnaePrincipal($dados),
                // 🔴 Endereço vem de `dados['endereco']`, nunca da raiz — foi o bug que zerou
                // `uf`/`municipio` em toda consulta desde a estreia da fonte.
                'uf' => $endereco['uf'] ?? null,
                'municipio' => $endereco['municipio'] ?? null,
                'endereco' => $this->enderecoTexto($endereco),
                'socios' => $this->socios($dados),
            ], static fn ($v) => $v !== null && $v !== '' && $v !== []);

            // Booleanos ficam FORA do `array_filter`: `false` é resposta ("não é do Simples"), e o
            // filtro de vazios os apagaria junto com os nulos.
            foreach (['simples_nacional', 'mei'] as $flag) {
                if (array_key_exists($flag, $dados)) {
                    $linhas[$i][$flag] = (bool) $dados[$flag];
                }
            }

            $linhas[$i]['total_socios'] = count((array) ($dados['qsa'] ?? []));
            $linhas[$i]['detalhada'] = true;
        }

        return $linhas;
    }

    /**
     * Quadro societário da empresa achada — quem MAIS está lá dentro com o alvo.
     *
     * Vem de graça na mesma resposta, e é o dado que transforma a linha de "o alvo tem uma empresa"
     * em material de trabalho: sócio oculto, cônjuge no quadro, laranja repetido entre empresas do
     * mesmo alvo. O CPF sai como a RFB publica (mascarado); não desmascaramos nada aqui.
     *
     * O corte existe pelo mesmo motivo do teto de enriquecimento: o jsonb do resultado não pode
     * virar megabytes por causa de uma sociedade com dezenas de cotistas. `total_socios` guarda o
     * número cheio, então a tela nunca mente sobre o tamanho do quadro.
     *
     * @param  array<string,mixed>  $dados
     * @return list<array<string,mixed>>
     */
    private function socios(array $dados): array
    {
        $qsa = is_array($dados['qsa'] ?? null) ? $dados['qsa'] : [];
        $teto = max(1, (int) config('rfb.socios_max_por_empresa', 12));

        return array_values(array_map(static fn ($s) => array_filter([
            'nome' => ((array) $s)['nome'] ?? null,
            'cpf_cnpj' => ((array) $s)['cpf_cnpj'] ?? null,
            'qualificacao' => ((array) $s)['qualificacao'] ?? null,
            'data_entrada' => ((array) $s)['data_entrada'] ?? null,
            'tipo' => ((array) $s)['tipo'] ?? null,
        ], static fn ($v) => $v !== null && $v !== ''), array_slice($qsa, 0, $teto)));
    }

    /** "6203-1/00 — Desenvolvimento e licenciamento de programas de computador". */
    private function cnaePrincipal(array $dados): ?string
    {
        foreach ((array) ($dados['cnaes'] ?? []) as $cnae) {
            $cnae = (array) $cnae;

            if (empty($cnae['principal'])) {
                continue;
            }

            $codigo = preg_replace('/\D/', '', (string) ($cnae['codigo'] ?? '')) ?? '';
            $codigo = strlen($codigo) === 7
                ? substr($codigo, 0, 4).'-'.substr($codigo, 4, 1).'/'.substr($codigo, 5, 2)
                : $codigo;
            $descricao = trim((string) ($cnae['descricao'] ?? ''));

            return trim($codigo.($codigo !== '' && $descricao !== '' ? ' — ' : '').$descricao) ?: null;
        }

        return null;
    }

    /** "AVENIDA MARCELINO PIRES, 6385, SALA 7 — VILA SAO FRANCISCO, DOURADOS/MS, CEP 79833-001". */
    private function enderecoTexto(array $e): ?string
    {
        $logradouro = trim(implode(' ', array_filter([
            trim((string) ($e['tipo_logradouro'] ?? '')),
            trim((string) ($e['logradouro'] ?? '')),
        ])));

        $cep = preg_replace('/\D/', '', (string) ($e['cep'] ?? '')) ?? '';
        $cidadeUf = trim(implode('/', array_filter([
            trim((string) ($e['municipio'] ?? '')),
            trim((string) ($e['uf'] ?? '')),
        ])));

        $linha = implode(', ', array_filter([
            $logradouro,
            trim((string) ($e['numero'] ?? '')),
            trim((string) ($e['complemento'] ?? '')),
        ]));

        $cauda = implode(', ', array_filter([
            trim((string) ($e['bairro'] ?? '')),
            $cidadeUf,
            strlen($cep) === 8 ? 'CEP '.substr($cep, 0, 5).'-'.substr($cep, 5) : null,
        ]));

        $texto = trim(implode(' — ', array_filter([$linha, $cauda])));

        return $texto !== '' ? $texto : null;
    }

    /** @param list<array<string,mixed>> $linhas */
    private function contarDetalhadas(array $linhas): int
    {
        return count(array_filter($linhas, static fn ($l) => ! empty(((array) $l)['detalhada'])));
    }

    private function mensagem(int $ativas, int $encerradas, ?string $competencia): string
    {
        if ($ativas === 0 && $encerradas === 0) {
            return 'Nenhuma participação societária encontrada no quadro da Receita Federal'
                .($competencia ? " (competência {$competencia})." : '.');
        }

        $partes = [];

        if ($ativas > 0) {
            $partes[] = $ativas.' participação(ões) no quadro atual';
        }

        if ($encerradas > 0) {
            $partes[] = $encerradas.' encerrada(s) desde a primeira carga';
        }

        return implode(' e ', $partes).($competencia ? " (competência {$competencia})." : '.');
    }
}
