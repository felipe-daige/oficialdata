import { config } from '../../config.js';
import { listarVm } from './vm.js';
import { executarAtoVm } from './vm-ato.js';
import { estadoPedidosVm } from './vm-estado.js';
import { prepararFormularioVm } from './vm-formulario.js';
import { protocolarPorCliqueVm } from './vm-clique.js';
import { prazoVm } from './vm-prazo.js';
import { mesmaCidade } from './certidao-formulario.js';
const n=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toUpperCase().trim();
const matricula=s=>String(s??'').replace(/\D/g,'').replace(/^0+/,'');
export const pedidoVmPermitido=()=>(process.env.RPA_ONR_VM_PERMITIR_PEDIDO??'false').toLowerCase()==='true';

/** A fila da conta é mantida somente até o protocolo, jamais esperando o cartório. */
export async function pedirVm(page,alvo) {
 let preparo;
 const listar=async()=>{
   const r=await listarVm(page);
   return r.pedidos.filter(p=>{
    const cartorio=p.cartorio.match(/^\s*(\d+)\s*[º°]?\s*-\s*(.+?)\s*-\s*([A-Z]{2})\s*$/);
    return cartorio && Number(cartorio[1])===Number(alvo.cartorio) && mesmaCidade(cartorio[2],alvo.municipio)
      && cartorio[3]===n(alvo.uf) && matricula(p.matricula)===matricula(alvo.matricula);
   }).map(p=>p.protocolo);
  };
 return executarAtoVm(alvo,{
  ...estadoPedidosVm(),permitir:pedidoVmPermitido(),teto:config.onr.tetoEmolumento,
  listar,
  reconciliar:()=>prazoVm(listar,20000),
  preparar:async()=>{preparo=await prazoVm(()=>prepararFormularioVm(page,alvo),85000);return preparo;},
  // Pela TELA desde 2026-10-15 (o POST por fetch voltava sem ato em MT); o preparo por fetch segue só cotando.
  protocolar:()=>prazoVm(()=>protocolarPorCliqueVm(page,alvo),150000),
  saldo:async()=>{const r=await prazoVm(()=>prepararFormularioVm(page,alvo),35000);return r.saldo;},
 });
}
