import base from './playwright.config.js';
import path from 'node:path';

const run = process.env.TU_CORRECTION_RUN || 'client-first';
if (!/^[a-z0-9-]+$/.test(run)) throw new Error('Invalid correction artifact run name.');
const artifacts = path.join('review/correction-artifacts/browser', run);
export default {
    ...base,
    webServer: process.env.TU_CORRECTION_SKIP_SERVERS === '1' ? undefined : base.webServer,
    outputDir: path.join(artifacts, 'test-results'),
    reporter: [['list'], ['json', { outputFile: path.join(artifacts, 'playwright.json') }], ['junit', { outputFile: path.join(artifacts, 'junit.xml') }]],
};
