<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Support\Documento;
use App\Support\NomeParte;

/**
 * Confere se o processo achado PELO NOME na lista de distribuição do TJSP é mesmo do cliente.
 *
 * A lista só traz nome; a ficha do eproc traz o documento da parte MASCARADO com os primeiros dígitos
 * (`WILLIAN RICARDO FERREIRA (328.**********)`). A régua (decisão do Felipe, 2026-10-02):
 *
 * - **descartado** — a parte com o nome do cliente tem prefixo de documento DIFERENTE: homônimo.
 * - **confirmado** — prefixo igual E o processo corre na região do cliente (cidade ou UF do cadastro).
 * - **provavel** — prefixo igual em outra região, ou a ficha não publica documento: quem decide é o
 *   usuário, com tudo lado a lado (`informacoes`), pelos botões "É meu cliente" / "Não é".
 *
 * Nunca decide sem a ficha: sem `partes_documentos` devolve `null` (ainda não conferido).
 */
class ConferenciaParteDistribuicao
{
    /** @return array<string, mixed>|null */
    public function conferir(Processo $processo): ?array
    {
        $extras = (array) $processo->extras;
        $partes = $extras['partes_documentos'] ?? null;
        $cliente = $processo->participante ?? $processo->cliente;

        if (! is_array($partes) || $partes === [] || $cliente === null) {
            return null;
        }

        $nomeCliente = trim((string) ($cliente->razao_social ?? $cliente->nome ?? ''));
        $alvo = NomeParte::normalizar($nomeCliente);
        $documento = Documento::normalizar((string) ($cliente->documento ?? ''));

        $daParte = collect($partes)->first(fn (array $p) => NomeParte::normalizar((string) ($p['nome'] ?? '')) === $alvo);
        $outras = collect($partes)->reject(fn (array $p) => $p === $daParte)->values();

        $informacoes = [
            'nome_no_processo' => $daParte['nome'] ?? null,
            'nome_do_cliente' => $nomeCliente,
            'polo' => $daParte['polo'] ?? null,
            'documento_no_processo' => $daParte['documento_mascarado'] ?? null,
            'documento_do_cliente' => $documento !== '' ? $this->mascarar($documento) : null,
            'comarca' => $processo->foro ?: ($extras['comarca'] ?? null),
            'vara' => $processo->vara,
            'regiao_do_cliente' => trim(implode(' / ', array_filter([$cliente->municipio ?? null, $cliente->uf ?? null]))) ?: null,
            'classe' => $processo->classe,
            'assunto' => $processo->assunto,
            'advogados_da_parte' => $daParte['advogados'] ?? [],
            'outras_partes' => $outras->map(fn (array $p) => trim(($p['polo'] ?? '').': '.($p['nome'] ?? '')))->all(),
        ];

        if ($daParte === null) {
            // A ficha não traz o nome do cliente (grafia diferente da lista): o usuário decide.
            return ['nivel' => 'provavel', 'motivo' => 'O nome do cliente não aparece igual na ficha do processo.'] + ['informacoes' => $informacoes];
        }

        $prefixo = (string) ($daParte['prefixo'] ?? '');

        if ($prefixo === '' || $documento === '') {
            return ['nivel' => 'provavel', 'motivo' => 'A ficha não publica o documento desta parte.', 'informacoes' => $informacoes];
        }

        if (! str_starts_with($documento, $prefixo)) {
            return ['nivel' => 'descartado', 'motivo' => 'Mesmo nome, documento diferente: homônimo.', 'informacoes' => $informacoes];
        }

        $mesmaRegiao = $this->mesmaRegiao($informacoes['comarca'], $processo->vara, $cliente->municipio ?? null, $cliente->uf ?? null, $processo->tribunal);

        return $mesmaRegiao
            ? ['nivel' => 'confirmado', 'motivo' => 'Nome, início do documento e região conferem.', 'informacoes' => $informacoes]
            : ['nivel' => 'provavel', 'motivo' => 'Nome e início do documento conferem, mas o processo corre fora da região do cliente.', 'informacoes' => $informacoes];
    }

    /** O processo corre na cidade do cliente — ou, sem cidade no cadastro, no estado dele. */
    private function mesmaRegiao(?string $comarca, ?string $vara, ?string $municipio, ?string $uf, ?string $tribunal): bool
    {
        $municipio = NomeParte::normalizar($municipio);
        $onde = NomeParte::normalizar(trim(($comarca ?? '').' '.($vara ?? '')));

        if ($municipio !== '' && $onde !== '') {
            return str_contains(' '.$onde.' ', ' '.$municipio.' ');
        }

        // Sem cidade: o TJSP só julga SP — UF igual basta como sinal fraco.
        return strtoupper((string) $uf) === 'SP' && $tribunal === '8.26';
    }

    private function mascarar(string $documento): string
    {
        return strlen($documento) === 11
            ? substr($documento, 0, 3).'.***.***-**'
            : substr($documento, 0, 2).'.'.substr($documento, 2, 3).'.***/****-**';
    }
}
