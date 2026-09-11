{{--
    Requerimento de CERTIDÃO DE DISTRIBUIÇÃO CRIMINAL DE SEGUNDA INSTÂNCIA — TJSP/DEPRO.

    🔴 Reprodução fiel do modelo oficial `Req-Certidao-Criminal-SegundaInstancia-{PF,PJ}.doc`
    (www.tjsp.jus.br/Download/Portal/Certidoes/Certidoes/CertidoesSegundaInstancia/, lido em
    2026-09-10). O texto do corpo, a base normativa e os rótulos dos campos são os DELE — não
    reescrever com palavras nossas: o DEPRO confere o requerimento contra o próprio modelo, e a
    norma que torna a certidão gratuita é citada nominalmente ali.

    O modelo manda "preencher de forma legível, com letra de forma ou DIGITADO" — é o que autoriza
    entregar isto digitado, em PDF, no lugar do `.doc` preenchido à mão.

    ⚠️ O campo "E-mail para entrega da certidão" é a chave de correlação do pedido
    (App\Support\EmailPedidoCertidao). Ele TEM de sair impresso: é por ele que o
    CertidaoEmailIngestor reconhece a resposta do tribunal. Ver o docblock da
    TjspCriminalSegundoGrauFonte.
--}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Requerimento — Certidão Criminal de 2ª Instância (TJSP)</title>
    <style>
        @page { margin: 2.5cm 2.2cm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11pt; color: #000; line-height: 1.55; }
        .cabecalho { text-align: center; margin-bottom: 26px; }
        .cabecalho .tribunal { font-size: 11pt; font-weight: bold; }
        .cabecalho .depro { font-size: 10pt; }
        h1 { font-size: 11pt; font-weight: bold; text-align: center; margin: 0 0 26px; text-transform: uppercase; }
        p { margin: 0 0 12px; text-align: justify; }
        .campo { margin: 0 0 10px; }
        .campo .rotulo { font-weight: bold; }
        .campo .valor { border-bottom: 1px solid #000; padding: 0 4px 1px; }
        .fecho { margin-top: 26px; }
        .assinatura { margin-top: 46px; text-align: center; }
        .assinatura .linha { border-top: 1px solid #000; display: inline-block; padding-top: 4px; min-width: 62%; }
        .assinatura .papel { font-size: 9.5pt; }
        .nota { margin-top: 34px; font-size: 8.5pt; color: #333; border-top: 1px solid #999; padding-top: 8px; }
    </style>
</head>
<body>

<div class="cabecalho">
    <div class="tribunal">TRIBUNAL DE JUSTIÇA DO ESTADO DE SÃO PAULO</div>
    <div class="depro">DEPARTAMENTO DE PROCESSAMENTO DE SEGUNDA INSTÂNCIA — DEPRO</div>
</div>

<h1>Certidão de Distribuição Criminal de Segunda Instância</h1>

{{-- Texto do modelo oficial, com a base normativa que fundamenta a gratuidade. --}}
<p>
    Eu, <strong>{{ $signatarioNome }}</strong>, CPF nº {{ $signatarioCpf }}, ao final assinado, venho
    ante a ilustre presença de Vossa Excelência requerer a expedição de <strong>CERTIDÃO CRIMINAL</strong>
    de forma gratuita, conforme determina as Normas de Serviço da Corregedoria Geral de Justiça,
    TOMO I, Cap. V, Seção V, art. 935 e Provimento Nº 2356/2016 do Conselho Superior da Magistratura,
    em nome de:
</p>

<div class="campo">
    <span class="rotulo">{{ $ehPf ? 'Nome (sem abreviaturas):' : 'Nome da Empresa (sem abreviaturas):' }}</span>
    <span class="valor">{{ $nome }}</span>
</div>

<div class="campo">
    <span class="rotulo">{{ $ehPf ? 'CPF:' : 'CNPJ:' }}</span>
    <span class="valor">{{ $documentoFormatado }}</span>
    <span class="rotulo" style="margin-left: 14px;">Contato:</span>
    <span class="valor">{{ $telefone }}</span>
</div>

{{-- 🔴 A chave de correlação do pedido. Ver a nota do topo. --}}
<div class="campo">
    <span class="rotulo">E-mail para entrega da certidão:</span>
    <span class="valor">{{ $emailEntrega }}</span>
</div>

<div class="campo">
    <span class="rotulo">Finalidade do pedido de certidão:</span>
    <span class="valor">{{ $finalidade }}</span>
</div>

<p class="fecho">Termos em que pede e aguarda deferimento.</p>

<p>São Paulo, {{ $dataExtenso }}.</p>

<div class="assinatura">
    <div class="linha">
        {{ $signatarioNome }}<br>
        <span class="papel">{{ $signatarioPapel }}</span>
    </div>
</div>

<div class="nota">
    O solicitante se responsabiliza pela veracidade das informações prestadas.
    Requerimento preenchido de forma digitada, na forma admitida pelo modelo oficial deste
    Departamento.
</div>

</body>
</html>
