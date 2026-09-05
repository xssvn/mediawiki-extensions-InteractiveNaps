const CreationDialog = require( './creationDialog.js' );


module.exports = function () {
    if ( mw.config.get( 'wgArticleId' ) === 0 && [ 'datamap', 'interactivemap' ].indexOf(
        mw.config.get( 'wgPageContentModel' )
    ) !== -1 ) {
        const windowManager = new OO.ui.WindowManager();
        windowManager.on( 'closing', ( _, closed ) => {
            closed.done( () => {
                windowManager.destroy();
            } );
        } );
        $( document.body ).append( windowManager.$element );

        const dialog = new CreationDialog( {
            size: 'large'
        } );
        windowManager.addWindows( [ dialog ] );
        windowManager.openWindow( dialog );
    }
};
