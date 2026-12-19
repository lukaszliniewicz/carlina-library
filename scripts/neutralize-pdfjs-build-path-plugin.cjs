'use strict';

class NeutralizePdfjsBuildPathPlugin {
	apply(compiler) {
		compiler.hooks.thisCompilation.tap('NeutralizePdfjsBuildPathPlugin', compilation => {
			const { Compilation, sources } = compiler.webpack;

			compilation.hooks.processAssets.tap(
				{
					name: 'NeutralizePdfjsBuildPathPlugin',
					stage: Compilation.PROCESS_ASSETS_STAGE_OPTIMIZE_INLINE,
				},
				assets => {
					const expression = /process\.getBuiltinModule\(["']module["']\)\.createRequire\(["']file:\/\/\/[^"']*\/node_modules\/pdfjs-dist\/build\/pdf\.mjs["']\)/g;
					const replacement = 'process.getBuiltinModule("module").createRequire(process.cwd()+"/pdfjs-dist/build/pdf.mjs")';
					let replacementCount = 0;
					const diagnostics = [];

					for (const [assetName, asset] of Object.entries(assets)) {
						if (!/\.js(?:\?|$)/.test(assetName)) {
							continue;
						}

						const source = asset.source().toString();
						const createRequireOffset = source.indexOf('createRequire');
						if (createRequireOffset >= 0) {
							diagnostics.push(`${assetName}: ${source.slice(createRequireOffset, createRequireOffset + 240)}`);
						}
						const portableSource = source.replace(expression, () => {
							replacementCount += 1;
							return replacement;
						});

						if (portableSource !== source) {
							compilation.updateAsset(assetName, new sources.RawSource(portableSource));
						}
					}

					if (replacementCount !== 1) {
						throw new Error(
							`Expected one pdfjs-dist build-path expression, found ${replacementCount}; review the portability transform before releasing. ${diagnostics.join(' | ')}`
						);
					}
				}
			);
		});
	}
}

module.exports = NeutralizePdfjsBuildPathPlugin;
