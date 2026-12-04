(function(root,factory){const value=factory();if(typeof module==="object"&&module.exports)module.exports=value;else root.JicRadar=value;})(globalThis,function(){
  function number(v){return v!==null&&v!==undefined&&v!==""&&Number.isFinite(Number(v))?Number(v):null}
  function buildRadar(data){
    const out=[], h=data.request_health;
    if(!h||h.state!=="available")out.push({level:"unknown",title:"POS request ledger",detail:"Not verified. Confirm migration and ledger access."});
    else {
      const {incomplete,missing_sales,duplicate_sale_links}=h, vals=[incomplete,missing_sales,duplicate_sale_links].map(number);
      if(vals.some(v=>v===null||v<0))out.push({level:"unknown",title:"POS request ledger",detail:"Check incomplete reporting data."});
      else out.push({level:vals.some(v=>v>0)?"review":"clear",title:"POS request ledger",detail:vals.some(v=>v>0)?`Reconcile ${vals[0]} incomplete, ${vals[1]} missing sales and ${vals[2]} duplicate sale links.`:"No exception in the recorded request checks. Historical sales may predate the ledger."});
    }
    const backup=data.backup_status;
    out.push(!backup?{level:"unknown",title:"Backup record",detail:"No backup record available. Check actual backup and restore evidence."}:{level:String(backup.status||"").toLowerCase()==="success"?"clear":"review",title:"Last recorded backup",detail:`${backup.status||"Unknown"} • ${backup.backup_at||"Date unavailable"}. A record is not a tested restore.`});
    out.push(Array.isArray(data.low_stock)?{level:data.low_stock.length?"review":"clear",title:"Low factory stock",detail:data.low_stock.length?`${data.low_stock.length} item(s) in the displayed low-stock list; review actual location balances.`:"No low stock in this returned list; confirm physical counts."}:{level:"unknown",title:"Low factory stock",detail:"Stock list not available."});
    out.push(Array.isArray(data.alerts)?{level:data.alerts.length?"review":"clear",title:"Operational alerts",detail:data.alerts.length?`${data.alerts.length} open alert(s) in the returned list.`:"No open alerts in the returned list. Not a security certification."}:{level:"unknown",title:"Operational alerts",detail:"Alert data unavailable."});
    return out;
  }return {buildRadar};
});
