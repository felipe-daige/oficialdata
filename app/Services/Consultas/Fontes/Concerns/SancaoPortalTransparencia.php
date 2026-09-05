<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Shape das sanções do Portal da Transparência (CEPIM, leniência, CEAF), confirmado no smoke pago
 * de 2026-07-29 (`portal-transparencia/leniencia`, Novonor):
 *
 *   data[0] = {cnpj, nome, orgao_sancionador, motivo, convenio, uf, sancoes: ["3 - ACORDO ..."]}
 *
 * O `data[0]` é o REGISTRO da sanção, não um envelope: quem sancionou, por quê e sob qual convênio
 * ficam no nível de cima, e `sancoes` é só a etiqueta do tipo. A base de lista guarda apenas os
 * itens da relação, então sem este merge o cliente paga R$ 1,00 e recebe `3 - ACORDO DE LENIÊNCIA
 * – LEI 12.846/2013` sem saber o órgão nem o motivo — e o presenter descarta chave sem rótulo, o
 * que tornaria o campo invisível mesmo se fosse persistido.
 *
 * Só enriquece o veredito POSITIVO: em `Negativa` não há registro, e em `INDETERMINADO` a origem
 * não respondeu a relação — carimbar contexto ali sugeriria conteúdo que não existe.
 *
 * O shape descrito acima é o da **revenda InfoSimples** (`provider() === 'infosimples'`). Com
 * `provider() === 'portal_transparencia'` o shape de origem é o da API oficial da CGU (1 item = 1
 * impedimento/acordo no `data[]` do topo, objeto estruturado) — ver `PortalTransparenciaTradutor` e
 * `docs/provedores/portal-transparencia/README.md` §4 (shapes medidos). No ramo nativo
 * `relacaoNoTopo()` é `true` e o `mapearSucesso()` deste trait fica inerte.
 */
trait SancaoPortalTransparencia
{
    /**
     * Campos do `data[0]` que descrevem a sanção. Todos precisam de rótulo em
     * `ResultadoDetalhePresenter::blocoConsultaPublica()`, senão a linha some da tela.
     *
     * @return array<int,string>
     */
    protected function camposContextoSancao(): array
    {
        return ['orgao_sancionador', 'motivo', 'convenio', 'uf'];
    }

    protected function mapearSucesso(array $data): array
    {
        $bloco = parent::mapearSucesso($data);

        if (($bloco['status'] ?? null) !== 'Positiva') {
            return $bloco;
        }

        // `nome` no nível do bloco alimenta o item "Nome" do card; dentro do registro ele se
        // repetiria em cada linha.
        $nome = trim((string) ($data['nome'] ?? $data['razao_social'] ?? ''));
        if ($nome !== '') {
            $bloco['nome'] = $nome;
        }

        $contexto = [];
        foreach ($this->camposContextoSancao() as $campo) {
            $valor = $data[$campo] ?? null;
            if (is_scalar($valor) && trim((string) $valor) !== '') {
                $contexto[$campo] = (string) $valor;
            }
        }

        if ($contexto === []) {
            return $bloco;
        }

        // O que a origem trouxe no item vence o contexto: se um dia a relação vier com objetos que
        // já tragam `orgao_sancionador` por registro, o valor do registro é o específico.
        $bloco['registros'] = array_map(
            fn ($registro) => is_array($registro) ? $registro + $contexto : ['descricao' => (string) $registro] + $contexto,
            (array) ($bloco['registros'] ?? []),
        );

        return $bloco;
    }
}
