'use strict';
// Exercise the production selection script with a small DOM event fixture.
// No browser/network or synthetic server responses are involved.
const assert = require('node:assert/strict');
function element() {
  const events = {};
  return {
    checked:false, disabled:false, indeterminate:false, textContent:'',
    classList:{selected:false,toggle(name,value){this.selected=value;}},
    addEventListener(type,fn){events[type]=fn;},
    fire(type,ev={}){events[type]?.(ev);},
    closest(){return this;},
    matches(){return false;}
  };
}
const form=element(); form.dataset={matches:'46'};
const boxes=Array.from({length:5},()=>element());
const manual=element(),all=element(),header=element(),counter=element(),page=element(),clear=element();
Object.defineProperty(manual,'checked',{get(){return !all.checked;},set(v){if(v)all.checked=false;}});
form.querySelector=(selector)=>selector.includes('value=manual')?manual:all;
form.querySelectorAll=(selector)=>selector==='.bulk-row'?boxes:[manual,all];
global.document={
 querySelectorAll(){return [];},
 getElementById(id){return {'bulk-form':form,'selection-count':counter,'select-header':header,'select-page':page,'clear-selection':clear}[id];}
};
require('../ui/bulk_manage.js');
assert.equal(counter.textContent,'0 selected on this page');
boxes[0].checked=true; boxes[0].fire('click');
boxes[3].checked=true; boxes[3].fire('click',{shiftKey:true});
assert.equal(boxes.filter(b=>b.checked).length,4); assert.equal(counter.textContent,'4 selected on this page'); assert(header.indeterminate);
page.fire('click'); assert(boxes.every(b=>b.checked)); assert(header.checked);
all.checked=true; all.fire('change'); assert.equal(counter.textContent,'All 46 matching selected'); assert(boxes.every(b=>b.disabled)); assert(header.disabled);
clear.fire('click'); assert(boxes.every(b=>!b.checked&&!b.disabled)); assert.equal(counter.textContent,'0 selected on this page');
header.checked=true; header.fire('change'); assert(boxes.every(b=>b.checked));
console.log('PASS production JS checkbox, shift-range, page/all matching and clear events');
