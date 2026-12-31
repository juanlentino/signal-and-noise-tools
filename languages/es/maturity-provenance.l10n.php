<?php
/**
 * The sentences of the provenance page of /maturity/, in Spanish.
 * How these files are used: inc/spanish-text.php.
 */
return array(
	'domain'       => 'signal-and-noise-tools',
	'plural-forms' => 'nplurals=2; plural=(n != 1);',
	'messages'     => array(
		'Canonical' => 'Canónico',
		'What exactly is signed?' => '¿Qué se firma exactamente?',
		'Deterministic normalization (sn-normalize, versioned per record, currently v2, which also signs the text carried in the theme\'s dynamic-block attributes) of the published text into canonical JSON (recursively sorted keys, stable bytes), hashed with SHA-256; the same bytes any independent implementation can rebuild' => 'El texto publicado pasa por una normalización determinística (sn-normalize, con versión en cada registro; hoy es la v2, que también firma el texto que llevan los atributos de los bloques dinámicos del tema) y queda en JSON canónico (claves ordenadas en todos los niveles, bytes estables), con hash SHA-256. Son los mismos bytes que puede reconstruir cualquier implementación independiente',
		'Signed' => 'Firmado',
		'Who vouches for it?' => '¿Quién lo avala?',
		'An Ed25519 signature over those exact bytes, the public key published as did:web and pinned off-site by an external key mirror and a DNS record - trust that leaves the site. The key mirror publishes history, not just the current key: retired keys stay listed inside dated validity windows so signatures made under them still verify, and the next key is committed by hash before it is ever used' => 'Una firma Ed25519 sobre esos bytes exactos. La clave pública está publicada como did:web y fijada también fuera del sitio, en un espejo externo de claves y en un registro DNS: la confianza no depende solo del sitio. El espejo publica el historial y no solo la clave actual: las claves retiradas siguen en la lista con sus fechas de validez, para que lo firmado con ellas se pueda seguir verificando, y el hash de la clave siguiente queda registrado antes de que esa clave se use',
		'Anchored' => 'Anclado',
		'When did it exist?' => '¿Cuándo existió?',
		'OpenTimestamps commits each version hash into Bitcoin, and every edit appends a new version to a public git ledger - a chain that records what changed and when' => 'OpenTimestamps ancla en Bitcoin el hash de cada versión, y cada edición suma una versión nueva a un libro público de registros en git: una cadena donde queda anotado qué cambió y cuándo',
		'Verifiable' => 'Verificable',
		'Can a reader check?' => '¿Lo puede comprobar un lector?',
		'A verifier at /verify runs in the reader\'s own browser (WebCrypto) and settles four plain-language verdicts - signature, content hash, live match, Bitcoin anchor - with no trust in this server' => 'En /verificar hay un verificador que corre en el propio navegador del lector (WebCrypto) y da cuatro veredictos en palabras simples (firma, hash del contenido, coincidencia con lo publicado y ancla en Bitcoin), sin que haga falta confiar en este servidor',
		'Notes' => 'Notas',
		'Provenance proves integrity and time, never truth - a signed mistake is still a mistake, provably mine and provably dated.' => 'La Firma de Origen prueba que un texto no se alteró y que ya existía en tal fecha, nunca que sea verdad: un error firmado sigue siendo un error, y se puede probar que es mío y de qué fecha es.',
		'Verification runs in the reader\'s browser, never on this server - a site vouching for itself proves nothing.' => 'La verificación corre en el navegador del lector, nunca en este servidor: que un sitio se avale a sí mismo no prueba nada.',
		'Key trust leaves the site: the public key is pinned by an external mirror and a DNS record, so a quietly swapped key is catchable.' => 'Para confiar en la clave no hace falta creerle solo al sitio: la clave pública está fijada en un espejo externo y en un registro DNS, y si alguien la cambia en silencio, se puede detectar.',
		'Every version is kept: edits append to the chain, never overwrite it.' => 'Se conservan todas las versiones: las ediciones se suman a la cadena, nunca la pisan.',
		'Network failure never impersonates cryptographic failure: an unreachable check reads unreachable, never failed.' => 'Una falla de red nunca se hace pasar por una falla criptográfica: un control sin respuesta dice que no hubo respuesta, nunca que falló.',
		'Unpublished and password-protected content never reaches the ledger, the credential, or the card.' => 'Lo que no está publicado o tiene contraseña nunca llega al libro de registros, ni a la credencial, ni a la tarjeta.',
		'The Bitcoin anchor walk names itself honestly: an attestation across independent sources, not an inclusion proof.' => 'El recorrido del ancla en Bitcoin se llama por lo que es: una atestación entre fuentes independientes, no una prueba de inclusión.',
		'No certificate authority, no annual ritual: trust is open keys plus Bitcoin, both inspectable by anyone.' => 'No hay autoridad certificante ni trámite anual: la confianza sale de claves abiertas y de Bitcoin, y cualquiera puede inspeccionar las dos cosas.',
		'How content provenance works' => 'Cómo funciona la Firma de Origen',
		'Four layers, each answering one question. Everything is deterministic - normalization, signing, anchoring - and the final judgment belongs to the reader: verification happens client-side, in your browser, against keys and anchors that live outside this site.' => 'Cuatro capas, y cada una responde una pregunta. Todo es determinístico (la normalización, la firma, el anclaje) y la última palabra la tiene el lector: la verificación corre en su propio navegador, contra claves y anclas que están fuera de este sitio.',
		'Every published Note is canonicalized, signed, Bitcoin-anchored, and verifiable in your own browser - provenance honest by construction.' => 'Cada nota publicada se normaliza, se firma y se ancla en Bitcoin, y la podés verificar en tu propio navegador: la Firma de Origen es honesta por cómo está hecha.',
		'Coverage' => 'Cobertura',
	),
);
