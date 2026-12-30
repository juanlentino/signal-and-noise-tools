<?php
/**
 * The sentences of /verify/ that the server prints, in Spanish. /verificar/ is the same document: inc/provenance-verify.php.
 * How these files are used: inc/spanish-text.php.
 */
return array(
	'domain'       => 'signal-and-noise-tools',
	'plural-forms' => 'nplurals=2; plural=(n != 1);',
	'messages'     => array(
		'Verify a note from juanlentino.com: recompute its content hash, check the Ed25519 signature under the published key, and confirm the OpenTimestamps proof against the Bitcoin block. Client-side, no account.' => 'Verificá una nota de juanlentino.com: recalculá el hash de su contenido, comprobá la firma Ed25519 con la clave publicada y confirmá la prueba de OpenTimestamps contra el bloque de Bitcoin. Todo en tu navegador, sin cuenta.',
		'Skip to content' => 'Saltar al contenido',
		'Four checks run right here, in your browser, against the public ledger and the Bitcoin chain. One honest caveat: the code running them was served by this site. If that is the trust you came to question, the section at the end of this page shows how to run the same checks without it.' => 'Acá mismo, en tu navegador, se hacen cuatro controles contra el libro público de registros y la cadena de Bitcoin. Una aclaración honesta: el código que los hace te lo manda este sitio. Si es eso lo que viniste a poner en duda, al final de esta página se muestra cómo hacer los mismos controles sin depender del sitio.',
		'Verdict' => 'Veredicto',
		'Withdrawn by the publisher' => 'Retirado por el editor',
		'This record\'s publisher says it was wrong.' => 'El editor de este registro dice que estaba mal.',
		'The record has %1$snot%2$s been deleted. It stays exactly where it was published — anyone who fetched, cited or compared against it can still find what was actually said. This withdrawal is published beside it, signed by the same key and anchored in the same chain.' => 'El registro %1$sno%2$s se borró. Sigue exactamente donde se publicó: quien lo haya consultado, citado o usado para comparar todavía puede encontrar lo que decía en realidad. El retiro está publicado al lado, firmado con la misma clave y anclado en la misma cadena.',
		'Paste a Note URL, or a note id' => 'Pegá la dirección o el id de una nota',
		'https://…/a-note-slug or a note id' => 'https://…/una-nota o el id de una nota',
		'Verify' => 'Verificar',
		'Verification sections' => 'Secciones de la verificación',
		'The four checks' => 'Los cuatro controles',
		'Proof walk' => 'Recorrido de la prueba',
		'Compare versions' => 'Comparar versiones',
		'Each one runs against a different witness: this site, the independent git ledger, and the Bitcoin chain. Any of them can contradict the others.' => 'Cada uno se hace contra un testigo distinto: este sitio, el libro de registros independiente en git y la cadena de Bitcoin. Cualquiera de ellos puede contradecir a los otros.',
		'Live match' => 'Coincidencia con lo publicado',
		'Bitcoin anchor' => 'Ancla en Bitcoin',
		'The chain of custody, value by value: the hash this Note’s signature covers, the independent ledger’s leaf, and the Bitcoin transaction and block that seal it. Each is labeled with where it was read from, so the independence of the three witnesses is visible, not asserted.' => 'La cadena de custodia, valor por valor: el hash que cubre la firma de esta nota, la hoja del libro independiente, y la transacción y el bloque de Bitcoin que lo sellan. Cada uno dice de dónde se leyó. Así podés ver que los tres testigos son independientes, en vez de tener que creerlo.',
		'Verify a Note above, and the four values it rests on appear here.' => 'Cuando verifiques una nota arriba, acá van a aparecer los cuatro valores en los que se apoya.',
		'Every signed version stays on the chain. Pick two version numbers to see, word by word, what changed between them. Each side is labeled by its own anchor state.' => 'Todas las versiones firmadas quedan en la cadena. Elegí dos números de versión para ver, palabra por palabra, qué cambió de una a otra. En cada lado figura el estado de su ancla.',
		'Note id' => 'Id de la nota',
		'From version' => 'Desde la versión',
		'To version' => 'Hasta la versión',
		'Compare' => 'Comparar',
		'Don’t trust this page either' => 'Tampoco confíes en esta página',
		'Every check above was run by JavaScript this site served — so the page can vouch for the ledger, but not for itself. The same checks exist as a small standalone program inside the public ledger repository. It needs Node 22 and nothing else: no packages, no this-site, no trust in the page you are reading.' => 'Todos los controles de arriba se hicieron con JavaScript que te mandó este sitio. Por eso la página puede responder por el libro de registros, pero no por sí misma. Los mismos controles están en un programa chico e independiente, dentro del repositorio público de registros. Necesita Node 22 y nada más: no usa paquetes ni este sitio, y no hace falta confiar en la página que estás leyendo.',
		'What you are trusting then: the code in your clone, which you can read first — it is a few small files — and one public block-explorer lookup for the Bitcoin header. %s in the repository walks through every check it runs and every byte it recomputes.' => 'Entonces confiás en dos cosas: en el código que clonaste, que podés leer antes porque son unos pocos archivos chicos, y en una consulta a un explorador público de bloques para el encabezado de Bitcoin. En el repositorio, %s explica cada control que hace el programa y cada byte que recalcula.',
		'Releases of the verifier are built in the repository’s public CI and published with a build attestation, so a downloaded copy can prove which commit built it. The attestation’s anchor is the code host itself — reading the code in your clone remains the trust floor. VERIFY.md’s “Verify the verifier” section shows the check and states plainly what it does and does not prove.' => 'Las versiones del verificador se compilan en la CI pública del repositorio y se publican con una atestación de compilación. Con ella se puede comprobar de qué commit salió una copia descargada. La atestación se apoya en el mismo lugar donde se aloja el código, y la base de la confianza sigue siendo leer el código que clonaste. La sección «Verify the verifier» de VERIFY.md muestra el control y dice con claridad qué prueba y qué no.',
		'Git ledger' => 'Libro de registros en git',
		'Verification runs in JavaScript, in your own browser. Enable it to run the checks. Nothing is sent anywhere by doing so.' => 'La verificación usa JavaScript y se hace en tu propio navegador. Activalo para hacer los controles. No se envía nada a ningún lado.',
	),
);
