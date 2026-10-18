<?php

namespace Tests\Fixtures\Seeu;

final class PublicoSintetico
{
    public static function formulario(): string
    {
        return <<<'HTML'
<form id="buscaProcessoForm"><input name="numeroProcesso"><input name="nomeParte" value=""><select name="tipo"><option value="1" selected>CNJ</option></select></form>
<script>document.getElementById("buscaProcessoForm").action = '/seeu/processo/consultaPublica.do?_tj=abc';</script>
HTML;
    }

    public static function ficha(): string
    {
        return <<<'HTML'
<meta http-equiv="Content-Type" content="text/html; charset=ISO-8859-1">
<form id="processoBuscaForm"><h3>Processo 0041994-04.2018.8.09.0017</h3><table>
<tr><td><label>Classe Processual:</label></td><td>386 - Execução da Pena<script>tokenSecreto</script></td></tr>
<tr><td><label>Assunto Principal:</label></td><td>Pena Privativa de Liberdade</td></tr>
<tr><td><label>Nível de Sigilo:</label></td><td>Público</td></tr>
<tr><td><label>Comarca/Subseção:</label></td><td>TJGO - Comarca de teste</td></tr>
<tr><td><label>Juízo:</label></td><td>Vara de Execução Penal</td></tr>
<tr><td><label>Juiz:</label></td><td>Magistrado Sintético</td></tr>
<tr><td><label>Extinto:</label></td><td>Não</td></tr></table>
<div id="tabprefix1"><h4>Executado</h4><table><tbody><tr><td>Parte Sintética</td><td></td><td></td></tr></tbody></table></div>
<input name="token" value="tokenSecreto"><a href="/seeu/ajaxUtils.do?_tj=tokenSecreto">link</a></form>
<script>var varAjaxMovimentacoesmov1Grau1 = new AjaxJspTag.HtmlContent(
"/seeu/ajaxUtils.do?_tj=def", {parameters: "dummy=true", doPost: true});</script>
HTML;
    }

    public static function movimentos(): string
    {
        return <<<'HTML'
<table id="idTableMovimentacoesmov1Grau1"><tbody>
<tr id="mov1GrauJUIZ,,,,,"><td></td><td>2</td><td>03/08/2026 10:25:01</td><td><b>PROFERIDO DESPACHO</b><br>Descrição sintética</td><td>Magistrado(a)</td></tr>
<tr id="rowmovimentacoes2" style="display:none"><td colspan="5"><div></div></td></tr>
<tr id="mov1GrauSERVIDOR,INVALIDO,SEMARQUIVO,,,"><td></td><td>1</td><td>02/08/2026 09:10:02</td><td><strike><b>JUNTADA INVALIDADA</b></strike></td><td>Servidor</td></tr>
</tbody></table>
HTML;
    }
}
