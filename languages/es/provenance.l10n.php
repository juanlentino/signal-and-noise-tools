<?php
/**
 * The steps and the DOI line that /provenance/ places, in Spanish: inc/provenance-render.php and inc/provenance-doi-line.php.
 * How these files are used: inc/spanish-text.php.
 */
return array(
	'domain'       => 'signal-and-noise-tools',
	'plural-forms' => 'nplurals=2; plural=(n != 1);',
	'messages'     => array(
		'Fetch the Note\'s <code>vN.json</code> from the git ledger.' => 'Bajá del libro de registros en git el <code>vN.json</code> de la nota.',
		'Recompute the normalization the record names in <code>payload.algo</code> (<code>sn-normalize-v1</code> or <code>sn-normalize-v2</code>) on the published text, rebuild the canonical JSON, and SHA-256 it: it must equal <code>content_hash</code>.' => 'Volvé a aplicarle al texto publicado la normalización que indica el registro en <code>payload.algo</code> (<code>sn-normalize-v1</code> o <code>sn-normalize-v2</code>), reconstruí el JSON canónico y calculá su SHA-256: tiene que ser igual a <code>content_hash</code>.',
		'Verify the Ed25519 <code>signature</code> against the public key below.' => 'Verificá la <code>signature</code> Ed25519 con la clave pública de abajo.',
		'Run <code>ots verify vN.ots</code>. Bitcoin attests the timestamp; no need to trust this site.' => 'Ejecutá <code>ots verify vN.ots</code>. Bitcoin da fe del sello de tiempo; no hace falta confiar en este sitio.',
		'Public key (Ed25519, base64):' => 'Clave pública (Ed25519, base64):',
		"%d document with a DOI\0%d documents with DOIs" => "%d documento con DOI\0%d documentos con DOI",
		"%d download all time\0%d downloads all time" => "%d descarga en total\0%d descargas en total",
		'%d in the last 30 days' => '%d en los últimos 30 días',
	),
);
