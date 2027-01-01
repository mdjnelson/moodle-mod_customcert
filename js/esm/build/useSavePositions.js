import{useCallback as u,useRef as V,useState as m}from"react";import{notifyException as q,savePositions as w}from"./repository";import{redirect as I}from"@moodle/lms/core/location";/**
 * Save lifecycle of the certificate rearranger.
 *
 * A save sends a snapshot of the element positions, and a successful response only confirms that
 * snapshot. Elements can keep moving while the request is in flight, so the editor is told exactly
 * which positions and moves were saved and decides for itself what that leaves unsaved.
 *
 * @module     mod_customcert/useSavePositions
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */function T(g){const{templateid:l,editurl:c,getElements:o,getMoveSequence:p,hasPendingInput:v,onPersisted:d,onLeave:f}=g,[S,i]=m(!1),[P,s]=m(null),t=V(!1),y=u(()=>t.current,[]),h=u(()=>{s(null)},[]),E=u(async(b,x)=>{if(t.current||!x())return;const r=o().map(({id:e,posx:n,posy:a})=>({id:e,posx:n,posy:a})),R=p();t.current=!0,i(!0),s(null);try{await w(l,r)}catch(e){t.current=!1,i(!1),s("failed"),await q(e);return}d(r,R),s("saved");const C=o().some(e=>{const n=r.find(({id:a})=>a===e.id);return n!==void 0&&(n.posx!==e.posx||n.posy!==e.posy)});if(b&&!C&&!v()){f(),I(c);return}t.current=!1,i(!1)},[c,o,p,v,f,d,l]);return{saving:S,saveResult:P,clearFailure:h,isSaving:y,save:E}}export{T as useSavePositions};
