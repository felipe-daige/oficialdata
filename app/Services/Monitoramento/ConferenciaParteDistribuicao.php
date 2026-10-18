<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Support\Documento;
use App\Support\NomeParte;

/**
 * Confere se o processo achado PELO NOME na lista de distribuição do TJSP é mesmo do cliente.
 *
 * A lista só traz nome; a ficha do eproc traz o documento da parte MASCARADO com os primeiros dígitos
 * (`WILLIAN RICARDO FERREIRA (328.**********)`). Régua revisada em 2026-10-04:
 *
 * - **descartado** — a parte com o nome do cliente tem prefixo de documento DIFERENTE: homônimo.
 * - **provavel** — prefixo igual, inclusive na mesma região, ou ficha sem documento: quem decide é o
 *   usuário, com tudo lado a lado (`informacoes`), pelos botões "É meu cliente" / "Não é".
 *
 * Nunca decide PF sem a ficha: sem `partes_documentos` devolve `null` (ainda não conferido).
 *
 * Empresa também permanece candidata quando só há razão social. Documento integral ou decisão
 * explícita registrada são necessários; sem isso, não confirmar identidade por raridade do nome.
 */
class ConferenciaParteDistribuicao
{
    /** @return array<string, mixed>|null */
    public function conferir(Processo $processo): ?array
    {
        $extras = (array) $processo->extras;
        $partes = $extras['partes_documentos'] ?? null;
        $cliente = $processo->participante ?? $processo->cliente;

        if ($cliente === null) {
            return null;
        }

        $nomeCliente = trim((string) ($cliente->razao_social ?? $cliente->nome ?? ''));
        $alvo = NomeParte::normalizar($nomeCliente);
        $documento = Documento::normalizar((string) ($cliente->documento ?? ''));

        if (strlen($documento) === 14 && (! is_array($partes) || $partes === [])) {
            return ['nivel' => 'provavel', 'motivo' => 'Razão social coincidente é candidata; falta vínculo documental ou conferência explícita.', 'informacoes' => [
                'nome_no_processo' => $nomeCliente,
                'nome_do_cliente' => $nomeCliente,
                'documento_do_cliente' => $this->mascarar($documento),
                'comarca' => $processo->foro ?: ($extras['comarca'] ?? null),
                'vara' => $processo->vara,
                'classe' => $processo->classe,
                'assunto' => $processo->assunto,
            ]];
        }

        if ((! is_array($partes) || $partes === []) && ! empty($extras['ficha_indisponivel'])) {
            return ['nivel' => 'provavel', 'motivo' => 'A ficha deste processo não está aberta para consulta: confira pelas partes e pelo local.', 'informacoes' => [
                'nome_no_processo' => $nomeCliente,
                'nome_do_cliente' => $nomeCliente,
                'documento_do_cliente' => $documento !== '' ? $this->mascarar($documento) : null,
                'comarca' => $processo->foro ?: ($extras['comarca'] ?? null),
                'vara' => $processo->vara,
                'regiao_do_cliente' => trim(implode(' / ', array_filter([$cliente->municipio ?? null, $cliente->uf ?? null]))) ?: null,
                'classe' => $processo->classe,
                'assunto' => $processo->assunto,
                // Sem ficha, as partes vêm da lista de distribuição (`polos` do processo).
                'outras_partes' => collect((array) $processo->polos)
                    ->flatMap(fn ($nomes, $polo) => array_map(fn ($n) => $polo.': '.trim($n), explode('|', (string) $nomes)))
                    ->reject(fn ($linha) => NomeParte::normalizar(substr($linha, strpos($linha, ':') + 1)) === $alvo)
                    ->values()->all(),
            ]];
        }

        if (! is_array($partes) || $partes === []) {
            return null;
        }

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

        $integral = (string) ($daParte['documento'] ?? $daParte['documento_mascarado'] ?? '');
        if ($documento !== '' && ! preg_match('/[*xX]/', $integral)
            && Documento::normalizar($integral) === $documento) {
            return ['nivel' => 'confirmado', 'motivo' => 'Documento integral publicado na parte confere com o cadastro.', 'informacoes' => $informacoes];
        }

        $prefixo = (string) ($daParte['prefixo'] ?? '');

        if ($prefixo === '' || $documento === '') {
            return ['nivel' => 'provavel', 'motivo' => 'A ficha não publica o documento desta parte.', 'informacoes' => $informacoes];
        }

        if (! str_starts_with($documento, $prefixo)) {
            return ['nivel' => 'descartado', 'motivo' => 'Mesmo nome, documento diferente: homônimo.', 'informacoes' => $informacoes];
        }

        $mesmaRegiao = $this->mesmaRegiao($informacoes['comarca'], $processo->vara, $cliente->municipio ?? null, $cliente->uf ?? null, $processo->tribunal);

        // Prefixo e região são indícios: homônimos podem compartilhar ambos.
        // A confirmação exige a decisão do usuário no fluxo de conferência.
        return ['nivel' => 'provavel', 'motivo' => $mesmaRegiao
            ? 'Nome, início do documento e região conferem, mas o documento mascarado não confirma a identidade.'
            : 'Nome e início do documento conferem, mas o processo corre fora da região do cliente.',
            'informacoes' => $informacoes];
    }

    /** Qualquer identidade nominal precisa de evidência; esta função não autoriza solver. */
    public function precisaDaFicha(Processo $processo): bool
    {
        return true;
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
