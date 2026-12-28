"use strict";
const base = location.pathname === "/customer" ? "customer" : "employee";
function expireSession() {
  document.body.replaceChildren();
  location.replace("/" + base + "-login.html");
  throw new Error("Session ended");
}

async function activeSession(portal) {
  const res = await fetch("/api/session", {cache: "no-store"});
  if (!res.ok) return expireSession();
  const user = await res.json();
  if (user.portal !== portal) return expireSession();
  document.querySelector("#logout").onclick = async () => {
    const result = await fetch("/api/logout", {
      method:"POST",headers:{"Content-Type":"application/json","X-CSRF-Token":user.csrf},body:"{}"
    });
    if (result.ok || result.status === 401) location.replace("/");
    else location.reload();
  };
  // Forget the previous view if this browser changes accounts in another tab.
  addEventListener("pageshow", e => {if (e.persisted) location.reload()});
  document.addEventListener("visibilitychange", async () => {
    if (document.hidden) {
      document.body.style.visibility = "hidden";
      return;
    }
    const response = await fetch("/api/session");
    if (!response.ok || (await response.json()).csrf !== user.csrf) return location.reload();
    document.body.style.visibility = "";
  });
  return user;
}
