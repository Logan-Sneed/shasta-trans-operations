"use strict";
const el = id => document.getElementById(id);
function node(tag, style, ...values) {
  const element = document.createElement(tag);
  element.className = style;
  element.append(...values);
  return element;
}
const labels = {BOOKED:"Booked",ASSIGNED:"Assigned", DISPATCHED:"In transit", DELIVERED:"Delivered", INVOICED:"Invoiced", CANCELLED:"Cancelled"};
const day = x => new Date(x+"T12:00:00").toLocaleDateString("en-US", {month:"short",day:"numeric"});
const pill = x => node("span", "status "+x.status, labels[x.status]);
const pair = (a,b) => node("div","pair",node("span","",a),node("b","",b));
const phase = (x,n) => ["BOOKED","ASSIGNED","DISPATCHED","DELIVERED","INVOICED"].indexOf(x.status)>=n;

function details(x){
  const panel = el("details");
  panel.replaceChildren(node("div","line",node("h2","",x.ref),pill(x)),
    node("h3","lane",x.origin," → ",x.destination),
    node("div","schedule",pair("Planned pickup",day(x.pickup_on)),
      pair(x.delivered_on?"Delivered":"Estimated delivery",day(x.delivered_on||x.due_on))));
  if (x.status==="CANCELLED"){
    panel.append(node("p","","Shipment cancelled. The original delivery schedule no longer applies."));
    return;
  }
  const timeline = node("ol","timeline");
  const steps = [["Booking confirmed",""],["Equipment assigned",""],["Dispatched",""],
    ["Delivered",x.delivered_on?day(x.delivered_on):""],["Invoice issued",x.number?day(x.issued_on):""]];
  steps.forEach(([title,when],i)=>{
    const done = phase(x,i);
    timeline.append(node("li",done?"done":"pending",node("span","",title),node("small","",done?(when||"Complete"):"Pending")));
  });
  panel.append(node("h3","", "Tracking timeline"),timeline);
  if(x.pod_ref)panel.append(node("div","proof",pair("Delivery proof reference",x.pod_ref)));
  if(x.number)panel.append(node("div","bill",pair("Invoice",x.number),
    pair("Amount",x.amount_usd.toLocaleString("en-US",{style:"currency",currency:"USD"})),
    pair("Issued",day(x.issued_on)),pair("Due",day(x.invoice_due))));
}

(async function(){
  const user = await activeSession("customer");
  el("account").textContent = user.role;
  let selected = "", generation = 0;
  async function refresh(){
    const turn = ++generation;
    try {
      const response = await fetch("/api/shipments");
      if(response.status===401||response.status===403)return expireSession();
      if(!response.ok)throw new Error();
      const rows = await response.json();
      if(turn!==generation)return;
      const list=el("loads");
      list.replaceChildren();
      el("notice").textContent = rows.length ? "" : "No confirmed shipments.";
      if(!rows.length){el("details").replaceChildren();return;}
      function select(x){
        selected=x.ref;
        for(const button of list.children)button.setAttribute("aria-pressed",String(button.dataset.ref===selected));
        details(x);
      }
      for(const x of rows){
        const button = node("button","shipment",node("div","line",node("b","",x.ref),pill(x)),
          node("strong","",x.origin+" → "+x.destination),
          node("small","",x.number || (x.delivered_on?"Delivered "+day(x.delivered_on):"Pickup "+day(x.pickup_on)+"  ·  Due "+day(x.due_on))));
        button.dataset.ref=x.ref;
        button.onclick=()=>{
          select(x);
          if(innerWidth<=760)el("details").scrollIntoView({block:"start"});
        };
        list.append(button);
      }
      select(rows.find(x=>x.ref===selected)||rows[0]);
    } catch {
      el("notice").textContent="Status unavailable. Check the local server and refresh.";
    }
  }
  el("refresh").onclick=refresh;
  await refresh();
})();
