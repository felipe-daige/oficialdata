<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDirectDataBase;

/**
 * Veículos vinculados a um CPF/CNPJ, âmbito NACIONAL — Direct Data
 * `GET /api/HistoricoVeiculosNacional`.
 *
 * Contrato: docs/provedores/directdata/README.md §6. Custo de tabela: R$ 1,80.
 *
 * 🔴 **É a única porta de veículo por CPF que existe para empresa privada, e por isso ela entra
 * mesmo entregando pela metade.** O índice reverso (documento → placas) vive no RENAVAM, que é
 * fechado: a Consulta Online SENATRAN cobra R$ 1,47 pela consulta DETALHADA (Portaria SENATRAN
 * 461/2025) e sai muito mais barata, mas exige credenciamento na plataforma Credencia,
 * peticionamento no SEI do Ministério dos Transportes sob a Portaria SENATRAN 922/2022, Termo de
 * Autorização, contrato com o Serpro e uma GCC — e o catálogo público dela só documenta entrada por
 * placa/chassi/Renavam. Enquanto o Termo não sair dizendo o contrário, esta é a única fonte com
 * busca reversa vendável, e a troca de fornecedor mantendo a chave é o caminho pronto (foi o que
 * `protestos` fez em 2026-08-27).
 *
 * ⚠️ **Fonte de DESCOBERTA, nunca de prova, e o card precisa dizer isso.** A origem é
 * `🌐 Fornecedor Externo` no catálogo — base revendida, não RENAVAM ao vivo — e **não aceita
 * `GERARCOMPROVANTE`** (§5 do contrato). Três buracos que decorrem disso, e nenhum se resolve
 * pagando mais nesta API:
 *
 * 1. **Sem `dataAquisicao`.** Sem data não há linha do tempo, e sem linha do tempo não se prova
 *    fraude à execução (art. 792 CPC).
 * 2. **Não distingue proprietário atual de ex-proprietário.** O nome diz "Histórico" e não há campo
 *    de status. Por isso todo bem extraído nasce em `Bem::VINCULO_INDETERMINADO` — inventar
 *    `proprietario` aqui seria afirmar o que a fonte não afirma.
 * 3. **Sem flag de gravame.** Saber se o veículo presta (alienação fiduciária, RENAJUD de outro
 *    credor) custa +R$ 1,90 por placa em `ConsultaVeicularEstadual`, que entra por PLACA. É a
 *    cadeia desenhada no §5: descobre barato aqui, aprofunda só onde achou.
 *
 * 📌 **MEDIDO em 2026-08-27** (1ª chamada paga, lote 401 / resultado 1291, CPF real com 3 carros).
 * O que o smoke corrigiu e o que confirmou:
 *
 * 🔴 **`ano` é o ANO DO VEÍCULO, não ano de competência.** A leitura anterior vinha do rótulo
 * "Ano de Competência" do painel do provedor e estava ERRADA: os três carros do mesmo CPF voltaram
 * 2020, 2016 e 2019 — datação de base seria o mesmo número nos três. Então temos o ano do carro, e
 * **não** temos a datação do snapshot. A base continua sendo anual (a irmã `Frotas` admite isso no
 * cardápio), só não dá para saber de QUANDO é o retrato — o que é pior, e é o que a especificidade
 * "Base anual" da vitrine tem de continuar dizendo.
 *
 * ⚠️ **`municipio` e `uf` do spec podem não vir.** Neste alvo os três veículos vieram sem os dois
 * campos. A leitura já é tolerante (`array_filter` derruba nulo), mas o card não pode prometer
 * localização: para penhora, onde o carro está é pergunta da `ConsultaVeicularEstadual`.
 *
 * ✅ Confirmados: `documento` volta MASCARADO (`049.214.259-90`), `proprietario` vem preenchido, e
 * o comprovante NOSSO é gerado (`comprovante_sintetico: true`) — o `FonteSemComprovanteDaOrigem`
 * fechou o ciclo.
 *
 * 📌 **Pendência que sobrou:** "nada consta" volta `200` com `quantidadeVeiculos: 0` ou `404`? Este
 * smoke só exercitou o caminho POSITIVO. A pergunta do `404` billable segue aberta para as
 * veiculares (a `ProtestosOnline` respondeu `200`). Falta também a periodicidade da base por
 * escrito, junto da auditoria de origem e base legal que o §9 item 8 do contrato exige das fontes
 * de Fornecedor Externo.
 */
class HistoricoVeicularFonte extends FonteDirectDataBase implements FonteSemComprovanteDaOrigem
{
    public const CHAVE = 'historico_veicular';

    /**
     * Teto de veículos aplanados. Transportadora devolve frota de centenas de placas, e o bloco vai
     * inteiro para o `resultado_dados` jsonb. O total real fica preservado em `total_registros`,
     * que vem de `quantidadeVeiculos` — a origem, não a contagem da relação truncada.
     */
    private const MAX_VEICULOS = 200;

    /**
     * Colunas do comprovante NOSSO. A origem não emite documento (`urlComprovante: null` em toda a
     * Direct Data, §5), então sem isto o cliente paga, vê 6 placas na tela e não tem o que anexar.
     *
     * `chassi` entra porque é o identificador que sobrevive à troca de placa. `municipio`/`uf`
     * ficam no mapa mesmo tendo vindo vazios no 1º smoke: coluna que não aparece em nenhum registro
     * simplesmente não vira coluna, então o comprovante sai do tamanho do que a origem respondeu.
     */
    public function colunasComprovante(): array
    {
        return [
            'placa' => 'Placa',
            'chassi' => 'Chassi',
            'marca_modelo' => 'Marca e modelo',
            'municipio' => 'Município',
            'uf' => 'UF',
            'ano' => 'Ano',
        ];
    }

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function slug(): string
    {
        return 'HistoricoVeiculosNacional';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.self::CHAVE, 1.80);
    }

    protected function mapearSucesso(array $retorno): array
    {
        $lista = is_array($retorno['veiculos'] ?? null) ? $retorno['veiculos'] : null;
        $veiculos = $this->achatar($lista ?? []);

        $quantidade = is_numeric($retorno['quantidadeVeiculos'] ?? null)
            ? (int) $retorno['quantidadeVeiculos']
            : null;

        // 🔴 Relação AUSENTE no `200` não é relação vazia ([[project-falso-nada-consta-lista]]).
        // Sem `quantidadeVeiculos` E sem `veiculos`, a origem não disse que o alvo não tem carro —
        // disse que não respondeu. Numa busca de bens, vender "Negativa" sobre silêncio é o pior
        // desfecho possível: o advogado deixa de pedir RENAJUD porque a tela disse que não há nada.
        if ($quantidade === null && $lista === null) {
            return [
                'status' => 'INDETERMINADO',
                'mensagem' => 'A origem respondeu sem informar a relação de veículos.',
            ];
        }

        $total = $quantidade ?? count($veiculos);
        $consta = $total > 0 || $veiculos !== [];

        return [
            'status' => $consta ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $consta,
            'total_registros' => $total,
            'total_veiculos' => $total,
            'documento_consultado' => $this->texto($retorno['documento'] ?? null),
            'proprietario' => $this->texto($retorno['proprietario'] ?? null),

            // Uma linha por VEÍCULO: a placa é o que encadeia para gravame, débito e FIPE.
            'registros' => $veiculos,

            // Não é acabamento: o card precisa dizer, no desfecho POSITIVO, que a relação não prova
            // propriedade atual. Sem esta linha a tela mostra 6 placas com cara de RENAJUD.
            'mensagem' => $consta
                ? "Constam {$total} veículo(s) relacionados a este documento. A base não informa a "
                    .'data de aquisição nem separa proprietário atual de ex-proprietário.'
                : 'Nenhum veículo relacionado a este documento na base consultada.',
        ];
    }

    /**
     * @param  array<int, mixed>  $veiculos
     * @return list<array<string, mixed>>
     */
    private function achatar(array $veiculos): array
    {
        $linhas = [];

        foreach ($veiculos as $veiculo) {
            if (! is_array($veiculo) || count($linhas) >= self::MAX_VEICULOS) {
                continue;
            }

            $linhas[] = array_filter([
                'placa' => $this->texto($veiculo['placa'] ?? null),
                'chassi' => $this->texto($veiculo['chassi'] ?? null),
                'marca_modelo' => $this->texto($veiculo['marcaModelo'] ?? null),
                'municipio' => $this->texto($veiculo['municipio'] ?? null),
                'uf' => $this->texto($veiculo['uf'] ?? null),
                // Ano do VEÍCULO (medido: 2020/2016/2019 em três carros do mesmo CPF).
                'ano' => $this->texto($veiculo['ano'] ?? null),
            ], fn ($v) => $v !== null);
        }

        return $linhas;
    }
}
