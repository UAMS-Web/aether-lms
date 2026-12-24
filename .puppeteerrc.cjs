// Puppeteer is a development dependency: CI renders a real certificate with it (UAMS-Web/aether-lms#12).
// No browser is downloaded on `npm ci`, so the jobs that do not render fetch none; the render job
// installs the one Browsershot launches with `npx puppeteer browsers install chrome-headless-shell`.
module.exports = {
    skipDownload: true,
};
