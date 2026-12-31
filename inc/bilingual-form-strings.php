<?php
/**
 * Signal & Noise Tools: the contact form's words in Argentine Spanish (voseo).
 *
 * Keyed by the English text, as the form or the forms plugin has it. A text
 * that is not here, or whose English was edited since, shows in English: add
 * the new English text with its Spanish. docs/BILINGUAL.md says how.
 *
 * Loaded by inc/bilingual-form.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the owner wrote in the form: labels, choices, notes, the button and
 * the message after sending.
 *
 * @return array<string,string>
 */
function sn_lang_form_owner_strings() {
	return array(
		'Your name'                        => 'Tu nombre',
		'Your email'                       => 'Tu email',
		'What is this about?'              => '¿De qué se trata?',
		'Choose one'                       => 'Elegí una opción',
		'Citing or building on the provenance research' => 'Citar o usar como base la investigación sobre la Firma de Origen',
		'Press or analyst enquiry'         => 'Consulta de prensa o de analistas',
		'Speaking, panel or closed-door discussion' => 'Charla, panel o conversación a puertas cerradas',
		'Remote music work (mixing, mastering, songwriting, production)' => 'Trabajo musical a distancia (mezcla, masterización, composición, producción)',
		'Business consulting'              => 'Consultoría de negocios',
		'Recruiter or hiring manager'      => 'Reclutamiento o contratación',
		'Something else'                   => 'Otra cosa',
		'Publication or institution'       => 'Publicación o institución',
		"Paper or argument you're engaging" => 'Paper o argumento al que te referís',
		'Outlet'                           => 'Medio',
		'Angle'                            => 'Enfoque',
		'Deadline'                         => 'Fecha límite',
		'Event'                            => 'Evento',
		'Date'                             => 'Fecha',
		'What you need from me'            => 'Qué necesitás de mí',
		'Project'                          => 'Proyecto',
		"Stage it's at"                    => 'En qué etapa está',
		'Tracking'                         => 'Grabación',
		'Mix'                              => 'Mezcla',
		'Master'                           => 'Masterización',
		'Released'                         => 'Publicado',
		'Timeline'                         => 'Plazos',
		'Company'                          => 'Empresa',
		'Position'                         => 'Puesto',
		'Message'                          => 'Mensaje',
		'Send'                             => 'Enviar',
		'<p>For anything regarding the studio, go <a href="https://panaceastud.io">here</a>.</p>' => '<p>Por cualquier tema del estudio, entrá <a href="https://panaceastud.io">acá</a>.</p>',
		'<p>For advice, mentorship, collab, "pick your brain", coffee, intro asks and project feedback, read <a href="/contact/personal/">the next page</a> before reaching out.</p>' => '<p>Si buscás un consejo, mentoría, una colaboración, una charla para sacarte dudas, un café, que te presente a alguien o una devolución sobre un proyecto, leé <a href="/contact/personal/">la página siguiente</a> antes de escribir.</p>',
		'<p>Sent. I read everything that lands in these inboxes; replies come from the same address.</p>' => '<p>Enviado. Leo todo lo que llega a estas casillas; las respuestas salen de la misma dirección.</p>',
	);
}

/**
 * What the forms plugin says itself: errors, states and hidden labels.
 *
 * @return array<string,string>
 */
function sn_lang_form_plugin_strings() {
	return array(
		'First name'                                  => 'Nombre',
		'Last name'                                   => 'Apellido',
		'Leave this field empty'                      => 'Dejá este campo vacío',
		'Send'                                        => 'Enviar',
		'This is required.'                           => 'Completá este campo.',
		'%s is required.'                             => 'Completá este campo.', // The error list names the field beside it.
		'That does not look like an email address.'   => 'Ese email no parece válido.',
		'That does not look like a web address.'      => 'Esa dirección web no parece válida.',
		'That is not one of the available options.'   => 'Esa no es una de las opciones.',
		'That is not a date we recognise.'            => 'Esa fecha no es válida.',
		'That is not in the expected format.'         => 'Ese dato no tiene el formato esperado.',
		'That is too short.'                          => 'Es demasiado corto.',
		'That is too long.'                           => 'Es demasiado largo.',
		'That number is too small.'                   => 'Ese número es demasiado bajo.',
		'That number is too large.'                   => 'Ese número es demasiado alto.',
		'Please check the form and try again.'        => 'Revisá el formulario y probá de nuevo.',
		'There are problems to fix.'                  => 'Hay datos para corregir.',
		'Sending…'                                    => 'Enviando…',
		'Sent.'                                       => 'Enviado.',
		'That did not send. Please try again.'        => 'No se pudo enviar. Probá de nuevo.',
		'This form expired. Please reload the page and try again.' => 'El formulario venció. Recargá la página y probá de nuevo.',
		'That form does not exist.'                   => 'Ese formulario no existe.',
		'Thank you. Your submission has been received.' => 'Gracias. Recibí tu mensaje.',
		'Fill it in again'                            => 'Completarlo de nuevo',
		'What is %1$d plus %2$d?'                     => '¿Cuánto es %1$d más %2$d?',
		'This form has been archived.'                => 'Este formulario ya no está disponible.',
		'This form is not open yet.'                  => 'Este formulario todavía no está abierto.',
		'This form is closed.'                        => 'Este formulario está cerrado.',
		'This form is no longer accepting responses.' => 'Este formulario ya no recibe respuestas.',
		'You have already responded to this form.'    => 'Ya respondiste este formulario.',
		'There is %d thing to fix:'                   => 'Hay %d dato para corregir:',
		'There are %d things to fix:'                 => 'Hay %d datos para corregir:',
	);
}
