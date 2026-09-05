<?php

namespace App\Services\Consultas\PjeConsultaApi;

use App\Support\Documento;

/**
 * A ficha JSON do `pje-consulta-api` traduzida para o registro que o produto persiste.
 *
 * ## Por que é um parser, e não um `json_decode` direto
 *
 * A origem devolve o processo inteiro em UM documento — partes, representantes com endereço,
 * 215 eventos, 41 expedientes. Guardar isso cru incharia o `jsonb` da consulta com dado que
 * ninguém lê e ainda assim deixaria o persistidor adivinhando onde mora cada campo. Aqui a
 * tradução acontece uma vez, no shape que `PjeConsultaApiProcessosFonteBase` e
 * `PersistenciaProcessos` já sabem consumir.
 *
 * ## 🔴 Os nomes das partes chegam ABREVIADOS da origem
 *
 * `V. R. Z. Q.`, `B. S. (. B. ). S. A.` — o tribunal publica assim, inclusive para pessoa
 * jurídica, e não há endpoint que devolva o nome inteiro sem login. **Não se reconstrói nome
 * a partir da abreviação:** o que o produto mostra é o que o tribunal publicou. Quem identifica
 * a parte é o DOCUMENTO, que vem inteiro em `login`.
 *
 * ⚠️ `login` NEM SEMPRE é documento — é o identificador de acesso da pessoa no PJe. Só vira
 * `documento` quando tem 11 ou 14 dígitos; qualquer outra coisa é descartada em vez de gravada
 * como CPF inválido, que contaminaria a busca por parte.
 *
 * ## O que esta família tem e as outras processuais não têm
 *
 * `expedientes[]` traz `dataCriacao`, `dataCiencia` e `fechado` — matéria-prima de PRAZO, que
 * `lacunas-cobertura.md` §1 registra como exclusividade do e-SAJ. Aqui vem estruturado, não
 * garimpado do texto do evento como no eproc.
 */
class FichaParser
{
    /**
     * A ficha inteira → um registro do shape `data[0].processos[]`.
     *
     * @param  array<string, mixed>  $ficha  corpo de `GET /processos/{id}`
     * @return array<string, mixed>  vazio quando o corpo não é uma ficha
     */
    public function ficha(array $ficha, int $grau): array
    {
        $numero = trim((string) ($ficha['numero'] ?? ''));

        if ($numero === '') {
            return [];
        }

        $movimentacoes = $this->movimentacoes($ficha['itensProcesso'] ?? []);

        return array_filter([
            'numero_processo' => $numero,
            // O `id` interno do tribunal. Guardado porque a ficha é endereçada por ele, não pelo
            // número: uma reconsulta com o id economiza a chamada de `dadosbasicos`.
            'id_origem' => (int) ($ficha['id'] ?? 0) ?: null,
            'grau' => $grau,
            'classe' => trim((string) ($ficha['classe'] ?? '')) ?: null,
            'assunto' => $this->assuntoPrincipal($ficha['assuntos'] ?? []),
            'assuntos' => $this->assuntos($ficha['assuntos'] ?? []),
            'orgao_julgador' => trim((string) ($ficha['orgaoJulgador'] ?? '')) ?: null,
            'data_distribuicao' => $this->data($ficha['distribuidoEm'] ?? null),
            'valor_acao' => isset($ficha['valorDaCausa']) ? (float) $ficha['valorDaCausa'] : null,
            'segredo_justica' => (bool) ($ficha['segredoJustica'] ?? false),
            'justica_gratuita' => (bool) ($ficha['justicaGratuita'] ?? false),
            // `tarefa` é a etapa atual do fluxo ("Aguardando apreciação pela instância superior").
            // É a coisa mais próxima de SITUAÇÃO que esta origem publica.
            'situacao' => trim((string) ($ficha['tarefa'] ?? '')) ?: null,
            'polo_ativo' => $this->polo($ficha['poloAtivo'] ?? []),
            'polo_passivo' => $this->polo($ficha['poloPassivo'] ?? []),
            // Peritos, MP, terceiros interessados. Fica separado dos dois polos porque não é parte
            // — misturar faria a vigilância acusar o perito como réu do próprio cliente.
            'polo_outros' => $this->polo($ficha['poloOutros'] ?? []),
            'movimentacoes' => $movimentacoes,
            'documentos' => $this->documentos($ficha['itensProcesso'] ?? []),
            'expedientes' => $this->expedientes($ficha['expedientes'] ?? []),
        ], fn ($v) => $v !== null && $v !== [] && $v !== '');
    }

    /**
     * Eventos → `{data, texto}`, da mais nova para a mais antiga.
     *
     * A origem já entrega nessa ordem e com `data` em ISO — não há o `dd/mm/aaaa` que obriga o
     * `DataBr::parse` nas outras processuais. Ainda assim a data é normalizada para `Y-m-d`: o
     * hash de deduplicação da persistência é `data|texto`, e um ISO com microssegundos faria o
     * MESMO ato nascer com identidade nova a cada consulta.
     *
     * @param  mixed  $itens
     * @return list<array{data: string, texto: string}>
     */
    private function movimentacoes(mixed $itens): array
    {
        if (! is_array($itens)) {
            return [];
        }

        $saida = [];

        foreach ($itens as $item) {
            if (! is_array($item)) {
                continue;
            }

            $texto = $this->textoLimpo((string) ($item['titulo'] ?? ''));
            $data = $this->data($item['data'] ?? null);

            if ($texto === '' || $data === null) {
                continue;
            }

            $saida[] = ['data' => $data, 'texto' => $texto];
        }

        return $saida;
    }

    /**
     * Os eventos que TÊM peça juntada.
     *
     * ⚠️ Guardados à parte das movimentações, e não dentro delas: o teor não viaja no texto do
     * ato porque o hash de deduplicação é `data|texto` — concatenar faria o mesmo ato mudar de
     * identidade conforme a peça tivesse sido listada ou não.
     *
     * `idUnicoDocumento` é o que endereça o download; `documentoSigiloso` e `publico` dizem se
     * ele abre sem login. Nada é baixado aqui: uma ficha com 21 peças viraria 21 requisições
     * numa consulta só.
     *
     * @param  mixed  $itens
     * @return list<array<string, mixed>>
     */
    private function documentos(mixed $itens): array
    {
        if (! is_array($itens)) {
            return [];
        }

        $saida = [];

        foreach ($itens as $item) {
            if (! is_array($item) || ! ($item['documento'] ?? false)) {
                continue;
            }

            $saida[] = array_filter([
                'id' => trim((string) ($item['idUnicoDocumento'] ?? '')) ?: null,
                'tipo' => trim((string) ($item['tipo'] ?? '')) ?: null,
                'titulo' => $this->textoLimpo((string) ($item['titulo'] ?? '')) ?: null,
                'formato' => trim((string) ($item['tipoConteudo'] ?? '')) ?: null,
                'data' => $this->data($item['data'] ?? null),
                'sigiloso' => (bool) ($item['documentoSigiloso'] ?? false),
                'publico' => (bool) ($item['publico'] ?? false),
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    /**
     * Intimações e notificações, com as duas datas que formam prazo.
     *
     * 🔴 `dataCiencia` é a data em que a parte tomou ciência — é dela que o prazo corre, não de
     * `dataCriacao`. É a mesma distinção que a spec do DJEN registra (CPC 224 §2º) e que já
     * produziu contagem errada uma vez. Guardar as duas separadas é o que permite contar certo
     * depois; fundir numa só apagaria a informação.
     *
     * `fechado` diz que o expediente já se encerrou — expediente aberto é prazo em curso.
     *
     * @param  mixed  $itens
     * @return list<array<string, mixed>>
     */
    private function expedientes(mixed $itens): array
    {
        if (! is_array($itens)) {
            return [];
        }

        $saida = [];

        foreach ($itens as $item) {
            if (! is_array($item)) {
                continue;
            }

            $saida[] = array_filter([
                'destinatario' => trim((string) ($item['destinatario'] ?? '')) ?: null,
                'tipo' => trim((string) ($item['tipo'] ?? '')) ?: null,
                'meio' => trim((string) ($item['meio'] ?? '')) ?: null,
                'criado_em' => $this->data($item['dataCriacao'] ?? null),
                'ciencia_em' => $this->data($item['dataCiencia'] ?? null),
                'fechado' => (bool) ($item['fechado'] ?? false),
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    /**
     * Um polo → linhas de texto, uma por participante.
     *
     * LINHA e não objeto, pelo mesmo motivo que `PjeProcessosFonteBase::chavesExtras()` registra:
     * é o que a tela publica, e quebrar em campos exigiria um parser de nome de parte que erra em
     * razão social com vírgula. A diferença aqui é que o DOCUMENTO vem estruturado da origem, e
     * ele viaja junto — é por ele que a vigilância casa a parte com o cliente.
     *
     * @param  mixed  $polo
     * @return list<string>
     */
    private function polo(mixed $polo): array
    {
        if (! is_array($polo)) {
            return [];
        }

        $linhas = [];

        foreach ($polo as $parte) {
            if (! is_array($parte)) {
                continue;
            }

            $nome = trim((string) ($parte['nome'] ?? ''));

            if ($nome === '') {
                continue;
            }

            $linha = $nome;

            if (($tipo = trim((string) ($parte['tipo'] ?? ''))) !== '') {
                $linha .= ' ('.$tipo.')';
            }

            if (($doc = $this->documentoDe($parte['login'] ?? null)) !== null) {
                $linha .= ' — '.$doc;
            }

            $advogados = $this->advogados($parte['representantes'] ?? []);

            if ($advogados !== []) {
                $linha .= ' — adv. '.implode(', ', $advogados);
            }

            $linhas[] = $linha;
        }

        return $linhas;
    }

    /**
     * Nomes dos representantes com papel de advogado.
     *
     * O `tipo` do representante é quem diz — a mesma lista carrega perito e procurador, e chamar
     * todos de advogado publicaria papel errado na ficha.
     *
     * @param  mixed  $representantes
     * @return list<string>
     */
    private function advogados(mixed $representantes): array
    {
        if (! is_array($representantes)) {
            return [];
        }

        $nomes = [];

        foreach ($representantes as $r) {
            if (! is_array($r) || strcasecmp((string) ($r['tipo'] ?? ''), 'ADVOGADO') !== 0) {
                continue;
            }

            if (($nome = trim((string) ($r['nome'] ?? ''))) !== '') {
                $nomes[] = $nome;
            }
        }

        return $nomes;
    }

    /**
     * `login` → CPF/CNPJ formatado, ou `null`.
     *
     * ⚠️ **Só 11 ou 14 dígitos.** O campo é o identificador de acesso da pessoa no PJe: pode ser
     * documento, pode ser matrícula, pode ser um login qualquer. Gravar o que não é documento
     * como se fosse contaminaria a busca por parte com uma chave que nunca casa.
     */
    private function documentoDe(mixed $login): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $login);

        if ($digitos === null || ! in_array(strlen($digitos), [11, 14], true)) {
            return null;
        }

        return Documento::formatar($digitos);
    }

    /** @param mixed $assuntos */
    private function assuntoPrincipal(mixed $assuntos): ?string
    {
        if (! is_array($assuntos)) {
            return null;
        }

        $primeiro = null;

        foreach ($assuntos as $a) {
            if (! is_array($a) || ($descricao = trim((string) ($a['descricao'] ?? ''))) === '') {
                continue;
            }

            if ($a['principal'] ?? false) {
                return $descricao;
            }

            $primeiro ??= $descricao;
        }

        return $primeiro;
    }

    /**
     * Assuntos com o CÓDIGO da tabela do CNJ, que é o que permite comparar entre tribunais.
     *
     * @param  mixed  $assuntos
     * @return list<array<string, mixed>>
     */
    private function assuntos(mixed $assuntos): array
    {
        if (! is_array($assuntos)) {
            return [];
        }

        $saida = [];

        foreach ($assuntos as $a) {
            if (! is_array($a) || ($descricao = trim((string) ($a['descricao'] ?? ''))) === '') {
                continue;
            }

            $saida[] = array_filter([
                'codigo' => trim((string) ($a['codigo'] ?? '')) ?: null,
                'descricao' => $descricao,
                'principal' => (bool) ($a['principal'] ?? false),
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    /**
     * ISO com microssegundos → `Y-m-d`.
     *
     * O corte é deliberado: a persistência deduplica por `data|texto`, e guardar
     * `2026-08-31T14:20:34.911131` faria o mesmo ato reaparecer como novo se a origem
     * recalculasse a fração de segundo.
     */
    private function data(mixed $bruta): ?string
    {
        $texto = trim((string) $bruta);

        if ($texto === '' || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[0] : null;
    }

    /**
     * Título do evento sem as quebras que a origem embute.
     *
     * A origem manda `"Disponibilizado\n(a) o(a) intimação no Diário"` — quebra no MEIO da
     * palavra. Sem colapsar, o texto entra no banco partido e o diff de movimentação acusa
     * mudança quando a origem só mudou a largura da coluna.
     */
    private function textoLimpo(string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }
}
