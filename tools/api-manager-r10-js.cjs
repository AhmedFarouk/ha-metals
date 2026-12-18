'use strict';
const assert=require('node:assert/strict');
const {buildParams,embedCode}=require('../public/assets/js/admin-api.js');
const base={country:'EG',lang:'ar',gold_purity:'21',silver_purity:'999',gold:[],silver:[],fx:[]};
let n=0;function test(name,fn){fn();console.log('PASS '+(++n)+' '+name);}
test('empty selection rejected',()=>assert.equal(buildParams(base),null));
test('gold only',()=>{let p=buildParams({...base,gold:['average_sell']});assert.equal(p.get('assets'),'gold');assert.equal(p.get('gold_metrics'),'average_sell');assert.equal(p.get('fx'),'0');assert.equal(p.has('silver_metrics'),false);});
test('independent metrics for both metals',()=>{let p=buildParams({...base,gold:['highest_sell'],silver:['average_buy']});assert.equal(p.get('assets'),'gold,silver');assert.equal(p.get('gold_metrics'),'highest_sell');assert.equal(p.get('silver_metrics'),'average_buy');});
test('FX only and selection',()=>{let p=buildParams({...base,fx:['sell','buy']});assert.equal(p.get('assets'),'none');assert.equal(p.get('fx_fields'),'buy,sell');assert.equal(p.get('fx'),'1');});
test('canonical ordering and uniqueness',()=>{let p=buildParams({...base,gold:['highest_sell','average_buy','average_buy']});assert.equal(p.get('gold_metrics'),'average_buy,highest_sell');});
test('country and language',()=>{let p=buildParams({...base,country:'SA',lang:'en',silver:['average_sell']});assert.equal(p.get('country'),'SA');assert.equal(p.get('lang'),'en');});
test('widget parameters',()=>{let p=buildParams({...base,gold:['average_sell'],fx:['sell']});let h=embedCode('https://example.test/widget.js',p);assert.match(h,/data-gold-metrics="average_sell"/);assert.match(h,/data-fx-fields="sell"/);assert.match(h,/data-gold-purity="21"/);});
test('HTML escaping',()=>{let h=embedCode('https://example.test/"<x>',new URLSearchParams({a:'"<&>'}));assert.ok(h.includes('&quot;&lt;x&gt;'));assert.ok(h.includes('data-a="&quot;&lt;&amp;&gt;"'));});
console.log('ALL '+n+' JS CHECKS PASSED');
