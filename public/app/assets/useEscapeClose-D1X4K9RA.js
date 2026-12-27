import{c as s}from"./createLucideIcon-Cmg0XV_2.js";import{w as a,a3 as f}from"./vue-vendor-YAc3Ncul.js";/**
 * @license @lucide/vue v1.17.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const d=[["circle",{cx:"12",cy:"12",r:"10",key:"1mglay"}],["path",{d:"M12 16v-4",key:"1dtifu"}],["path",{d:"M12 8h.01",key:"e9boi3"}]],p=s("info",d);/**
 * @license @lucide/vue v1.17.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const y=[["line",{x1:"19",x2:"5",y1:"5",y2:"19",key:"1x9vlm"}],["circle",{cx:"6.5",cy:"6.5",r:"2.5",key:"4mh3h7"}],["circle",{cx:"17.5",cy:"17.5",r:"2.5",key:"1mdrzq"}]],k=s("percent",y),e=[];function r(t){t.key!=="Escape"||e.length===0||e[e.length-1]()}function l(){e.length===1&&window.addEventListener("keydown",r)}function i(){e.length===0&&window.removeEventListener("keydown",r)}function m(t,c){a(t,n=>{if(n)e.push(c),l();else{const o=e.lastIndexOf(c);o!==-1&&e.splice(o,1),i()}}),f(()=>{const n=e.lastIndexOf(c);n!==-1&&e.splice(n,1),i()})}export{p as I,k as P,m as u};
