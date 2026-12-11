/**
 * Cloudflare Worker + Static Assets entry point for edgemarkconsult.com
 * - Handles /download?app=... (and legacy /download.php?app=...)
 * - Redirects large packages (>25 MiB) & video to GitHub Releases v1.0-packages
 * - Serves static HTML/CSS/JS/images with clean-URL support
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

const GH_RELEASE_BASE =
  "https://github.com/Wasleeyung/Edgemark-portfolio/releases/download/v1.0-packages";

export default {
  async fetch(request, env) {
    const url = new URL(request.url);
    const pathname = url.pathname;

    // 1. Installer download endpoint
    if (pathname === "/download" || pathname === "/download.php") {
      const appKey = (url.searchParams.get("app") || "").trim();
      const app = APPS[appKey];
      if (!app) {
        return new Response("Requested application not found.", {
          status: 404,
          headers: { "Content-Type": "text/plain; charset=utf-8" },
        });
      }
      const assetUrl = new URL(app.path, url.origin);
      const assetResp = await env.ASSETS.fetch(new Request(assetUrl, request));
      if (!assetResp.ok) {
        return new Response("Installer file is currently unavailable.", {
          status: 404,
          headers: { "Content-Type": "text/plain; charset=utf-8" },
        });
      }
      const country = request.headers.get("CF-IPCountry") || "XX";
      console.log(JSON.stringify({ event: "download", app: appKey, country }));

      const headers = new Headers(assetResp.headers);
      headers.set("Content-Type", "application/octet-stream");
      headers.set("Content-Disposition", `attachment; filename="${app.filename}"`);
      headers.set("Cache-Control", "no-store, max-age=0");
      headers.set("X-Robots-Tag", "noindex");
      return new Response(assetResp.body, { status: assetResp.status, headers });
    }

    // 2. Large package zips (>25 MiB) -> GitHub Releases
    if (pathname.startsWith("/downloads/packages/")) {
      const file = pathname.slice("/downloads/packages/".length);
      return Response.redirect(`${GH_RELEASE_BASE}/${file}`, 302);
    }

    // 3. Large hero video (>25 MiB) -> GitHub Releases
    if (pathname === "/assets/videos/construction-stage-sequence.mp4") {
      return Response.redirect(`${GH_RELEASE_BASE}/construction-stage-sequence.mp4`, 302);
    }

    // 4. Static assets with clean URL fallback (.html)
    let resp = await env.ASSETS.fetch(request);
    if (resp.status === 404 && !pathname.includes(".") && pathname !== "/") {
      const htmlUrl = new URL(pathname.replace(/\/$/, "") + ".html", url.origin);
      const htmlResp = await env.ASSETS.fetch(new Request(htmlUrl, request));
      if (htmlResp.ok) return htmlResp;
    }
    return resp;
  },
};
