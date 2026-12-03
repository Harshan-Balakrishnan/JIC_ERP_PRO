"use strict";
const {test}=require("node:test"),assert=require("node:assert/strict");
const {buildRadar}=require("../public/assets/js/owner-radar.js");
test("missing evidence remains unknown",()=>assert.equal(buildRadar({})[0].level,"unknown"));
test("exception requires attention, not accusation",()=>{const r=buildRadar({request_health:{state:"available",incomplete:1,missing_sales:0,duplicate_sale_links:0}});assert.equal(r[0].level,"review");assert.match(r[0].detail,/Reconcile/)});
test("zero measured exceptions does not promise fraud-free business",()=>{const r=buildRadar({request_health:{state:"available",incomplete:0,missing_sales:0,duplicate_sale_links:0}});assert.equal(r[0].level,"clear");assert.match(r[0].detail,/recorded/)});
