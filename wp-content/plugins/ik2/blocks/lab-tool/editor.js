( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el } = wp.element;
	const { useBlockProps } = wp.blockEditor;
	const { __ } = wp.i18n;

	const NOTES = {
		lab: __(
			'The tool appears here on the published page. Set its address in the Lab tool panel in the sidebar.',
			'ik2'
		),
		play: __(
			'The game appears here on the published page. Set its address in the Game panel in the sidebar.',
			'ik2'
		),
	};

	function Edit( { context } ) {
		return el(
			'div',
			useBlockProps( { className: 'ik-lab-tool' } ),
			el(
				'p',
				{ className: 'ik-lab-tool__note' },
				NOTES[ context.postType ] || NOTES.lab
			)
		);
	}

	registerBlockType( 'ik2/lab-tool', {
		apiVersion: 3,
		edit: Edit,
		save: () => null,
	} );
} )( window.wp );
