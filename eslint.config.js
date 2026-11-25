'use strict';

const { defineConfig, globalIgnores } = require( 'eslint/config' );
const wikimedia = require( 'eslint-config-wikimedia/flat' );

module.exports = defineConfig( [
	globalIgnores( [
		// Build
		'vendor/',

		// Language files written automatically by TranslateWiki
		'**/i18n/**/*.json',
		'!**/i18n/**/en.json',
		'!**/i18n/**/qqq.json'
	] ),

	{
		extends: [ wikimedia( 'client', 'jquery', 'mediawiki' ) ],
		languageOptions: {
			sourceType: 'commonjs',
			globals: {
				document: 'readonly',
				ext: 'readonly',
				location: 'readonly',
				mediaWiki: 'readonly',
				moment: 'readonly',
				mws: 'readonly',
				OOJSPlus: 'readonly',
				window: 'readonly'
			}
		},
		rules: {
			'es-x/no-array-prototype-includes': 'off',
			'max-len': 'off',
			'no-jquery/no-class-state': 'off',
			'no-jquery/no-global-selector': 'off',
			'no-prototype-builtins': 'off',
			'no-jquery/no-done-fail': 'warn',
			'mediawiki/no-unlabeled-buttonwidget': 'warn'
		}
	}
] );
