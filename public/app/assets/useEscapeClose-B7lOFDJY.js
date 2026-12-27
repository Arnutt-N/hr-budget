import{c as a}from"./createLucideIcon-Cmg0XV_2.js";import{w as f,a3 as r}from"./vue-vendor-YAc3Ncul.js";/**
 * @license @lucide/vue v1.17.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const d=[["circle",{cx:"12",cy:"12",r:"10",key:"1mglay"}],["path",{d:"M12 16v-4",key:"1dtifu"}],["path",{d:"M12 8h.01",key:"e9boi3"}]],h=a("info",d),e=[];function c(t){t.key!=="Escape"||e.length===0||e[e.length-1]()}function u(){e.length===1&&window.addEventListener("keydown",c)}function s(){e.length===0&&window.removeEventListener("keydown",c)}function w(t,o){f(t,n=>{if(n)e.push(o),u();else{const i=e.lastIndexOf(o);i!==-1&&e.splice(i,1),s()}}),r(()=>{const n=e.lastIndexOf(o);n!==-1&&e.splice(n,1),s()})}export{h as I,w as u};
