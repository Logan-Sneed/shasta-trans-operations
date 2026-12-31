"use strict";
// Addresses and the REST nonce are printed on <body> by the plugin.
const config = {...document.body.dataset};
// Signed-in REST calls need the nonce, or WordPress treats them as anonymous.
async function request(path, options = {}) {
  const response = await fetch(config.api + path, {cache: "no-store", ...options, headers: {"X-WP-Nonce": config.nonce, ...options.headers}});
  // A nonce stops working when the session it belongs to ends.
  if (response.status === 403 && (await response.clone().json().catch(() => ({}))).code === "rest_cookie_invalid_nonce") expireSession();
  return response;
}
function expireSession() {
  document.body.replaceChildren();
  location.replace(config.login);
  throw new Error("Session ended");
}

async function activeSession(portal) {
  const res = await request("/session");
  if (!res.ok) return expireSession();
  const user = await res.json();
  if (user.portal !== portal) return expireSession();
  document.querySelector("#logout").onclick = async () => {
    const result = await request("/logout", {method: "POST", headers: {"Content-Type": "application/json"}, body: "{}"});
    if (result.ok || result.status === 401) location.replace(config.home);
    else location.reload();
  };
  // Forget the previous view if this browser changes accounts in another tab.
  addEventListener("pageshow", e => {if (e.persisted) location.reload()});
  document.addEventListener("visibilitychange", async () => {
    if (document.hidden) {
      document.body.style.visibility = "hidden";
      return;
    }
    // The nonce stops working if this browser signed out or changed accounts elsewhere.
    const response = await request("/session");
    if (!response.ok || (await response.json()).name !== user.name) return location.reload();
    document.body.style.visibility = "";
  });
  return user;
}
