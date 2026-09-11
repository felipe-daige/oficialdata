<?php

namespace App\Services\Consultas\Requerimento;

use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\PdfReport;

/**
 * Monta o requerimento de **Certidão de Distribuição Criminal de Segunda Instância** do TJSP, na
 * forma que o Departamento de Processamento de Segunda Instância (DEPRO) recebe: um documento
 * preenchido, assinado e anexado a um e-mail.
 *
 * 🔴 **Reprodução do modelo oficial, não redação nossa.** O tribunal publica
 * `Req-Certidao-Criminal-SegundaInstancia-{PF,PJ}.doc` e confere o que chega contra ele. O texto e
 * a base normativa (Normas de Serviço da CGJ, TOMO I, Cap. V, Seção V, art. 935 + Provimento
 * 2356/2016 do CSM) são citados nominalmente porque é o que fundamenta a **gratuidade** — pedido
 * sem essa citação é pedido de certidão paga.
 *
 * 🟢 **Digitar é admitido pela própria origem:** *"Preencher de forma legível, com letra de forma
 * ou digitado"*. É o que autoriza entregar PDF no lugar do `.doc` preenchido à mão — não temos
 * LibreOffice no contêiner, e mesmo com ele preencher um binário do Word seria pior de manter que
 * uma Blade.
 *
 * ⚠️ **Quem assina é uma PESSOA, e ela se responsabiliza** (*"O solicitante se responsabiliza pela
 * veracidade das informações prestadas"*). Por isso o signatário vem de config, nunca de default
 * silencioso: requerimento sem signatário identificado não é peça válida, e sair com o nome errado
 * é pior que não sair.
 */
class RequerimentoTjspCriminal2g
{
    /** Nome do arquivo anexado ao e-mail do tribunal. */
    public const ARQUIVO = 'requerimento-certidao-criminal-2g-tjsp.pdf';

    private const MESES = [
        1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    /** O requerimento renderizado em PDF, pronto para anexar. */
    public function pdf(array $params): string
    {
        return PdfReport::render('requerimentos.tjsp-criminal-2g', $this->dados($params))->output();
    }

    /** O mesmo documento em HTML — o que o PDF imprime, sem a camada de renderização. */
    public function html(array $params): string
    {
        return view('requerimentos.tjsp-criminal-2g', $this->dados($params))->render();
    }

    /**
     * ⚠️ Um requerimento só existe com signatário e com o endereço de entrega. Faltando qualquer um
     * dos dois, falhar aqui é de graça; descobrir depois custa os 5 dias úteis do tribunal e um
     * estorno.
     *
     * @return array<string, mixed>
     */
    private function dados(array $params): array
    {
        $documento = Documento::normalizar((string) ($params['cnpj'] ?? $params['cpf'] ?? $params['documento'] ?? ''));
        $email = trim((string) ($params['email_envio'] ?? ''));
        $signatario = trim((string) config('advocacia.requerimento.signatario_nome', ''));

        if ($documento === '' || $email === '' || $signatario === '') {
            throw new \InvalidArgumentException(
                'Requerimento do TJSP exige documento do alvo, e-mail de entrega do pedido e signatário configurado.'
            );
        }

        return [
            'nome' => trim((string) ($params['razao_social'] ?? $params['nome'] ?? '')),
            'documentoFormatado' => Documento::formatar($documento) ?? $documento,
            'ehPf' => Documento::ehCpf($documento),
            'emailEntrega' => $email,
            'finalidade' => trim((string) ($params['finalidade'] ?? '')),
            'telefone' => trim((string) config('advocacia.requerimento.telefone', '')),
            'signatarioNome' => $signatario,
            'signatarioCpf' => trim((string) config('advocacia.requerimento.signatario_cpf', '')),
            'signatarioPapel' => trim((string) config('advocacia.requerimento.signatario_papel', 'Assinatura do Interessado')),
            'dataExtenso' => $this->dataExtenso(),
        ];
    }

    /**
     * "10 de setembro de 2026" — a forma que o modelo do tribunal usa ("São Paulo, ___ de ___ de
     * ___"). Data de SÃO PAULO, nunca a do relógio do Laravel: um requerimento enviado às 22h daqui
     * sairia datado do dia seguinte em UTC, e a data do pedido é o marco de contagem do prazo.
     */
    private function dataExtenso(): string
    {
        [$dia, $mes, $ano] = array_map('intval', explode('/', HoraBr::agora('d/m/Y')));

        return sprintf('%d de %s de %d', $dia, self::MESES[$mes], $ano);
    }
}
