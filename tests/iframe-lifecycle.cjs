// Run against a same-origin parent fixture containing one iframe whose child
// includes the real EvoUI script. CDP GC distinguishes retained DOM from garbage
// awaiting collection. The unmodified runtime retains one document per reload.
module.exports = async function qualifyIframeLifecycle(page, url, cycles = 20) {
    await page.goto(url);
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Network.setCacheDisabled', {cacheDisabled: true});
    const samples = [];
    try {
        for (let cycle = 0; cycle <= cycles; cycle++) {
            if (cycle) {
                await page.locator('iframe').evaluate((frame, cycle) => {
                    const next = new URL(frame.src);
                    next.searchParams.set('cycle', cycle);
                    frame.src = next.href;
                }, cycle);
            }
            await page.waitForFunction(cycle => {
                const frame = document.querySelector('iframe');
                return frame?.contentDocument?.readyState === 'complete'
                    && frame.contentWindow.EvoUI
                    && (!cycle || new URL(frame.contentWindow.location.href).searchParams.get('cycle') === String(cycle));
            }, cycle);
            if (cycle % 5 === 0) {
                await cdp.send('HeapProfiler.collectGarbage');
                samples.push({cycle, dom: await cdp.send('Memory.getDOMCounters'),
                    heap: await cdp.send('Runtime.getHeapUsage')});
            }
        }
        const start = samples[0], end = samples.at(-1);
        if (end.dom.documents > start.dom.documents + 2
            || end.dom.nodes > start.dom.nodes * 1.2 + 100) {
            throw Object.assign(new Error('Closed iframe documents accumulated'), {samples});
        }
        // A restored page must still follow its parent theme, without creating
        // another observer each time pageshow is dispatched.
        const child = page.frames().find(frame => frame.parentFrame());
        await child.evaluate(() => {
            dispatchEvent(new PageTransitionEvent('pagehide', {persisted: true}));
            dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true}));
            dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true}));
        });
        await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'evodark'));
        await child.waitForFunction(() => document.documentElement.getAttribute('data-theme') === 'evodark');
        return samples;
    } finally {
        await cdp.detach();
    }
};
