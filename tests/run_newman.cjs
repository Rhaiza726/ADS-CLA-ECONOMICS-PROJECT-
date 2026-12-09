const fs = require('fs');
const path = require('path');
const scratch = process.argv[2];
const newman = require(path.resolve(process.argv[3]));
const fixture = JSON.parse(fs.readFileSync(path.join(scratch, 'fixture.json')));
const environment = require(path.resolve('postman/ADS.postman_environment.json'));
for (const entry of environment.values) {
    if (entry.key === 'fixture_password') entry.value = fixture.fixture_password;
    if (entry.key === 'ocr_api_key') entry.value = fixture.OCR_API_KEY;
}
newman.run({
    collection: require(path.resolve('postman/ADS.postman_collection.json')),
    environment, workingDir: process.cwd(), timeoutRequest: 35000,
    reporters: [],
}, (error, result) => {
    if (error) {
        console.log(error.name);
        process.exitCode = 1;
        return;
    }
    const summary = {
        stats: result.run.stats,
        requests: result.run.executions.map(run => ({
            name: run.item.name, status: run.response?.code ?? null,
            assertions: run.assertions?.length ?? 0,
        })),
        failures: result.run.failures.map(fail => ({
            name: fail.source.name, test: fail.error.test ?? fail.error.name,
            message: fail.error.message,
        })),
    };
    fs.writeFileSync(path.join(scratch, 'newman-summary.json'), JSON.stringify(summary, null, 2));
    console.log(JSON.stringify(summary.stats));
    for (const failure of summary.failures) console.log(JSON.stringify(failure));
    process.exitCode = summary.failures.length ? 1 : 0;
});
