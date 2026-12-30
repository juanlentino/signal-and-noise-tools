<?php
/**
 * The sentences of the a11y page of /maturity/, in Spanish.
 * How these files are used: inc/spanish-text.php.
 */
return array(
	'domain'       => 'signal-and-noise-tools',
	'plural-forms' => 'nplurals=2; plural=(n != 1);',
	'messages'     => array(
		'Reach' => 'Llegar',
		'Can everyone get in?' => '¿Puede entrar todo el mundo?',
		'Skip links, landmarks, and a heading order a screen reader can walk - structure first, styling second' => 'Enlaces para saltar al contenido, puntos de referencia y títulos en un orden que un lector de pantalla puede seguir: primero la estructura, después el estilo',
		'Drive' => 'Manejar',
		'Can everyone operate it?' => '¿Lo puede usar todo el mundo?',
		'Full keyboard navigation with visible focus; nothing on the site requires a pointer' => 'Se navega entero con el teclado, con el foco siempre a la vista; nada en el sitio obliga a usar un puntero',
		'Calm' => 'Respetar',
		'Does it respect settings?' => '¿Sigue la configuración del lector?',
		'A reduced-motion preference is honored as an instruction, and forced-colors and high-contrast modes are supported rather than fought' => 'La preferencia de movimiento reducido se cumple como una instrucción, y el sitio funciona con los modos de colores forzados y de alto contraste en vez de ir contra ellos',
		'Read' => 'Leer',
		'Can everyone read it?' => '¿Lo puede leer todo el mundo?',
		'Type scale, contrast, and spacing designed to a named standard - WCAG 2.1 AA, self-assessed, with the assessor named as the site itself' => 'Los tamaños de letra, el contraste y los espacios están diseñados según un estándar declarado, WCAG 2.1 AA; es una autoevaluación, y se aclara que la hace el propio sitio',
		'Admit' => 'Admitir',
		'What is still broken?' => '¿Qué falta arreglar?',
		'The gaps are published next to the wins, with a way to report what the self-assessment missed' => 'Lo que falta se publica al lado de lo que ya está, con una forma de avisar lo que la autoevaluación pasó por alto',
		'Keyboard navigation' => 'Navegación con el teclado',
		'Reduced motion' => 'Movimiento reducido',
		'Forced colors' => 'Colores forzados',
		'Accessibility is a design-system requirement, not a bolt-on.' => 'La accesibilidad es un requisito del sistema de diseño, no algo que se agrega al final.',
		'Self-assessed means exactly that: the standard is named, and so is who checked.' => 'Autoevaluado quiere decir exactamente eso: se dice cuál es el estándar y también quién controló.',
		'The gaps are published next to the wins.' => 'Lo que falta se publica al lado de lo que ya está.',
		'Motion asks permission: a reduced-motion setting is an instruction, not a suggestion.' => 'El movimiento lo decide el lector: si configuró movimiento reducido, eso es una instrucción, no una sugerencia.',
		'Forced colors are the reader\'s choice; the site adapts to them, never overrides them.' => 'Los colores forzados los elige el lector: el sitio se adapta a ellos y nunca los pisa.',
		'Keyboard is a first-class input, not a fallback.' => 'El teclado vale tanto como el mouse: no es un último recurso.',
		'A report from a reader outranks the self-assessment.' => 'El aviso de un lector pesa más que la autoevaluación.',
		'Decoration never carries meaning alone.' => 'Ningún significado depende solo de la decoración.',
		'Structural scans repair heading order, and every repair is fingerprint-bound - a fix that cannot prove the block is still where it was does not land.' => 'Las revisiones de estructura corrigen el orden de los títulos, y cada corrección queda atada a una huella: si no puede probar que el bloque sigue donde estaba, no se aplica.',
		'Contrast is enforced per palette, never per token - every ink/surface pair re-checked against each palette the site serves, and non-text edges held to 3:1 with alpha composited against the real surface beneath, not assumed opaque.' => 'El contraste se exige en cada paleta, nunca color por color: cada par de tinta y fondo se vuelve a controlar con cada paleta que usa el sitio, y los bordes que no son texto tienen que dar 3:1 con su transparencia calculada sobre el fondo real, sin darlos por opacos.',
		'A description is checked as the name a screen reader would announce, never as an attribute - artwork drawn inline carries no alt attribute to find, so a sweep that looks for one calls every drawing broken.' => 'Una descripción se controla por el nombre que anunciaría un lector de pantalla, nunca por un atributo: un dibujo hecho dentro de la página no tiene atributo alt, y una revisión que lo busque da por rotos todos los dibujos.',
		'Coverage is not quality: a filename echoed, a caption repeated, or a description naming a category rather than the picture is raised for a person to accept or reject - never silently rewritten.' => 'Que haya una descripción no quiere decir que sea buena: si repite el nombre del archivo o el epígrafe, o si nombra una categoría y no la imagen, se le señala a una persona para que la acepte o la rechace. Nunca se reescribe en silencio.',
		'How accessibility works here' => 'Cómo funciona la accesibilidad acá',
		'Five layers, from structure a screen reader can walk to a public list of what is still broken. The standard is WCAG 2.1 AA, self-assessed, and the honest part is the last layer: the gaps are named, and a reader\'s report outranks the assessment.' => 'Cinco capas, desde una estructura que un lector de pantalla puede seguir hasta una lista pública de lo que falta arreglar. El estándar es WCAG 2.1 AA, autoevaluado. La honestidad está en la última capa: ahí se nombra lo que falta, y el aviso de un lector pesa más que la evaluación.',
		'Accessibility as a design-system requirement, to a named standard, with the remaining gaps published next to the wins.' => 'La accesibilidad como requisito del sistema de diseño, según un estándar declarado, y con lo que todavía falta publicado al lado de lo que ya está.',
	),
);
