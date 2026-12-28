// Types for the browser tests, which compile without allowJs.
export function searchDataProblems( html: string ): string[];
export function menuLinks( html: string, base: string ): string[];
export function cacheStatus( headers: Headers ): {
	cached: boolean;
	status: string;
};
