/*
 * The current versions, for the first page of the guide. The free one comes
 * from the plugin's package.json. The Pro plugin lives in another repository,
 * so its version is the newest entry in the guide's own changelog.
 */
import plugin from '../../package.json';
import changelog from './content/docs/reference/changelog.md?raw';

const found = /^## Datelark Pro\s+### (\d+\.\d+\.\d+)/m.exec( changelog );
if ( ! found ) {
	throw new Error( 'No Datelark Pro version found in changelog.md.' );
}

export const free = plugin.version;
export const pro = found[ 1 ];
