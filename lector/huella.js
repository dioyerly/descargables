/* Huella de un PDF: la exacta del archivo y la del contenido (por si otra app lo volvió a guardar) */
const hex64=async b=>[...new Uint8Array(await crypto.subtle.digest('SHA-256',b))].map(x=>x.toString(16).padStart(2,'0')).join('');
async function huellaTexto(pdf){const n=pdf.numPages,P=[...new Set([1,2,3,4,5,Math.ceil(n/2),n])].filter(i=>i<=n);let t='',m='';for(const i of P){const p=await pdf.getPage(i);if(i==1){const v=p.getViewport({scale:1});m=Math.round(v.width)+'x'+Math.round(v.height)}t+='|'+(await p.getTextContent()).items.map(x=>x.str).join('').toLowerCase().replace(/[^\p{L}\p{N}]+/gu,'')}
 if(t.length<120)return'';return hex64(new TextEncoder().encode(n+'|'+m+t))}
if(typeof module!='undefined')module.exports={huellaTexto};
