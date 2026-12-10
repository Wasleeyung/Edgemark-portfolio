/**
 * Cloudflare Pages Function replacing download.php
 * Streams installer files from static /downloads/ assets with attachment headers.
 */
const APPS = {
  "safe-transfer": {
    path: "/downloads/AutoStruct_Tekla_to_SAFE_Foundation_Transfer_V1.0_Setup.exe",
    filename: "AutoStruct_Tekla_to_SAFE_Foundation_Transfer_V1.0_Setup.exe",
  },
  "rebar-pro": {
    path: "/downloads/AutoStruct_Rebar_Engineering_Pro_V1.11_Setup.exe",
    filename: "AutoStruct_Rebar_Engineering_Pro_V1.11_Setup.exe",
  },
  "staircase-basic": {
    path: "/downloads/EDGEMARK_AutoStruct_Staircase_Basic_V1.0_Web_Setup.exe",
    filename: "EDGEMARK_AutoStruct_Staircase_Basic_V1.0_Web_Setup.exe",
  },
};

export async function onRequest(context) {
  const url = new URL(context.request.url);
  const appKey = (url.searchParams.get("app") || "").trim();
  const app = APPS[appKey];

  if (!app) {
    return new Response("Requested application not found.", {
      status: 404,
      headers: { "Content-Type": "text/plain; charset=utf-8" },
    });
  }

  const assetUrl = new URL(app.path, url.origin);
  const assetResp = await context.env.ASSETS.fetch(new Request(assetUrl, context.request));

  if (!assetResp.ok) {
    return new Response("Installer file is currently unavailable.", {
      status: 404,
      headers: { "Content-Type": "text/plain; charset=utf-8" },
    });
  }

  const country = context.request.headers.get("CF-IPCountry") || "XX";
  console.log(JSON.stringify({ event: "download", app: appKey, country }));

  const headers = new Headers(assetResp.headers);
  headers.set("Content-Type", "application/octet-stream");
  headers.set("Content-Disposition", `attachment; filename="${app.filename}"`);
  headers.set("Cache-Control", "no-store, max-age=0");
  headers.set("X-Robots-Tag", "noindex");

  return new Response(assetResp.body, {
    status: assetResp.status,
    headers,
  });
}
