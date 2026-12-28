// Types for the browser tests, which compile without allowJs.
export function searchDataProblems( html: string ): string[];
export function menuLinks( html: string, base: string ): string[];
export function pageLinks( html: string, base: string ): string[];
export function canonicalProblem( html: string, url: string ): string | null;
export function hasPlaceholderPrices( html: string ): boolean;
export function oversizedThumbnails( html: string ): number;
export function sitemapEntries(
	xml: string
): { url: string; hasImage: boolean }[];
export function woocommerceVersion( html: string ): string;
export function wordpressVersion( html: string ): string;
export function cacheStatus( headers: Headers ): {
	cached: boolean;
	status: string;
};
