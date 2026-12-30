<?php
/**
 * The sentences of the ops page of /maturity/, in Spanish.
 * How these files are used: inc/spanish-text.php.
 */
return array(
	'domain'       => 'signal-and-noise-tools',
	'plural-forms' => 'nplurals=2; plural=(n != 1);',
	'messages'     => array(
		'Watch' => 'Vigilar',
		'What checks the site?' => '¿Qué controla al sitio?',
		'A scheduled health scan runs more than a dozen independent checks across the stack and raises a standing attention flag when anything reads wrong - a flag that stays up until a person clears the cause' => 'Una revisión de salud programada hace más de una docena de controles independientes en todo el sistema y, cuando algo da mal, deja un aviso a la vista hasta que una persona resuelve la causa',
		'Probe' => 'Probar',
		'Who watches from outside?' => '¿Quién mira desde afuera?',
		'Uptime is probed from outside the site\'s own infrastructure, because a server reporting itself healthy proves little about whether readers can reach it' => 'La disponibilidad se prueba desde afuera de la infraestructura del sitio: que un servidor diga que está sano prueba poco sobre si los lectores pueden llegar',
		'Narrate' => 'Relatar',
		'Can the site explain itself?' => '¿El sitio puede explicar qué hizo?',
		'Scheduled work leaves a plain-language narration of what ran and what changed, so "what happened overnight" is a read, not an investigation' => 'El trabajo programado deja un relato, en palabras simples, de lo que corrió y de lo que cambió: para saber «qué pasó anoche» alcanza con leer, no hay que investigar',
		'Clean' => 'Limpiar',
		'What happens to leftovers?' => '¿Qué pasa con lo que queda de antes?',
		'A theme or plugin update replaces the whole folder of the old version, so its files do not stay behind' => 'Al actualizar el tema o el plugin se reemplaza la carpeta entera de la versión anterior, y sus archivos no quedan ahí',
		'Gate' => 'Controlar',
		'How does change arrive?' => '¿Cómo llega un cambio?',
		'Every change ships through automated review gates and lands versioned and tagged, with the changelog public - so what is running is always a fact, never a guess' => 'Cada cambio pasa por controles automáticos de revisión y sale con versión y etiqueta, y el registro de cambios es público: siempre se sabe qué está corriendo, nunca se supone',
		'Health scans' => 'Revisiones de salud',
		'Outside-in uptime' => 'Disponibilidad medida desde afuera',
		'Overnight narration' => 'Relato de la noche',
		'Clean updates' => 'Actualizaciones limpias',
		'Release gates' => 'Controles antes de publicar',
		'A healthy readout must be able to go red: any check that cannot fail is decoration.' => 'Un tablero en verde tiene que poder ponerse en rojo: un control que no puede fallar es decoración.',
		'Silence is not success - scheduled work reports what it did, and a quiet failure is treated as the worst kind.' => 'Que no haya avisos no quiere decir que todo salió bien: el trabajo programado informa lo que hizo, y una falla callada se trata como la peor.',
		'Zero and unknown are different answers, and the site never confuses them.' => 'Cero y desconocido son respuestas distintas, y el sitio nunca las confunde.',
		'An unreachable check reads unreachable, never failed and never passed.' => 'Un control sin respuesta dice que no hubo respuesta, nunca que falló ni que salió bien.',
		'The site is watched from outside itself; self-reporting alone is not evidence.' => 'Al sitio se lo vigila desde afuera: lo que dice de sí mismo no alcanza como prueba.',
		'A theme or plugin update replaces the old version whole: files that are no longer part of it do not stay behind.' => 'Al actualizar el tema o el plugin, la versión anterior se reemplaza entera: no quedan archivos que ya no formen parte.',
		'Machines review every change before a person ships it, and every release is tagged and reversible.' => 'Las máquinas revisan cada cambio antes de que una persona lo publique, y cada versión lleva etiqueta y se puede revertir.',
		'Operational history is kept: what ran, when, and what it touched.' => 'Se guarda el historial de las operaciones: qué corrió, cuándo y qué tocó.',
		'Operational state answers from one surface, not several - what the site checks of itself, what runs on a schedule, whether readers can reach it, and what is deployed are read in the same place, and any of them may answer unknown.' => 'El estado de las operaciones se lee en un solo lugar, no en varios: qué controla el sitio de sí mismo, qué corre programado, si los lectores pueden llegar y qué versión está en línea. Cualquiera de esos puntos puede responder que no se sabe.',
		'What the site mails its owner is built from operational facts alone - no generated prose and no reader-facing content rides the path, so nothing written into a page can arrive in the inbox wearing the site\'s own voice.' => 'Los correos que el sitio le manda a su dueño se arman solo con hechos de la operación: por ahí no pasa prosa generada ni contenido para lectores, y nada escrito en una página puede llegar a la casilla como si lo dijera el sitio.',
		'How this site runs itself' => 'Cómo funciona este sitio por sí solo',
		'Five layers of self-operation, each shaped by an incident that taught it something. The site checks itself on a schedule, gets checked from outside, narrates its own overnight work, replaces old versions whole, and only changes through gates.' => 'Cinco capas para que el sitio se ocupe de sí mismo, cada una con la forma que le dio un incidente que dejó una enseñanza. El sitio se controla a horas programadas, lo controlan desde afuera, cuenta lo que hizo cada noche y reemplaza enteras las versiones anteriores, y ningún cambio entra sin pasar por los controles.',
		'The site checks itself on a schedule, gets checked from outside, narrates its own work, replaces old versions whole, and only changes through gates.' => 'El sitio se controla a horas programadas, lo controlan desde afuera, cuenta lo que hizo y reemplaza enteras las versiones anteriores, y ningún cambio entra sin pasar por los controles.',
	),
);
