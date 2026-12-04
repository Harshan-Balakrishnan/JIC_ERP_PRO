"use strict";
// Owner-side read-only compatibility check; no network, DB, storage or publishing calls.
const fs=require("node:fs");
const {validatePublication,indicativeBasket}=require("../contracts/publication-v1.cjs");
function read(path){const stat=fs.statSync(path);if(!stat.isFile()||stat.size>4*1024*1024)throw new Error("Invalid input");return JSON.parse(fs.readFileSync(path,"utf8"));}
try{
  const args=process.argv.slice(2);
  if(args.length!==2&&args.length!==4)throw new Error("Usage: node tools/validate-publication.cjs projection.json bindings.json [website|android basket.json]");
  const value=validatePublication({mode:"erp-preview",projection:read(args[0]),bindings:read(args[1])});
  const output=args.length===4?indicativeBasket(value,args[2],read(args[3])):{validated:true,mode:value.mode,items:value.projection.items.length,website:value.bindings.website.length,android:value.bindings.android.length,writePerformed:false};
  console.log(JSON.stringify(output,null,2));
}catch{console.error("Validation stopped. Check approved bindings, date, currency and availability.");process.exitCode=1;}
