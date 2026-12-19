export const forbiddenBuildPathPatterns = [
	{ label: 'file URL', pattern: /file:\/\/\//i },
	{
		label: 'Linux user directory',
		pattern: /\/home\/[^/\s"'`]+(?:\/[^\s"'`]*)?/,
	},
	{ label: 'Linux root directory', pattern: /\/root\/[^\s"'`]+/ },
	{ label: 'macOS user directory', pattern: /\/Users\/[^\s"'`]+/ },
	{ label: 'Windows user directory', pattern: /[A-Za-z]:[\\/]Users[\\/][^\s"'`]+/i },
];

export function findBuildPortabilityViolations(source) {
	const sourceWithoutApprovedVirtualHome = source
		.replace(/(^|[\s;,])HOME=\/home\/web_user(?=$|[\s,;])/gm, '$1')
		.replace(
			/(^|[,{])(\s*)(?:["']HOME["']|HOME)\s*:\s*["']\/home\/web_user["'](?=\s*[,}])/gm,
			'$1$2'
		);

	return forbiddenBuildPathPatterns
		.filter(({ pattern }) => pattern.test(sourceWithoutApprovedVirtualHome))
		.map(({ label }) => label);
}
