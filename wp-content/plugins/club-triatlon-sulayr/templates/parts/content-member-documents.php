<?php
/**
 * «Mis documentos» in Mi cuenta → Documentos (SPEC-DOCUMENTOS §14.3).
 * Needs: $documents (object[]), $givers (string[]), $guardian (string),
 *        $is_full (bool), $consent (string), $privacy (string, HTML).
 */

use ClubTriatlonSulayr\Modules\Members\Documents\MemberDocuments;
use ClubTriatlonSulayr\Modules\Members\Documents\MemberDocumentsAccount;
use ClubTriatlonSulayr\Modules\Members\MemberConsents;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="sulayr-documents sulayr-my-documents">
    <section class="sulayr-documents-group" aria-labelledby="sulayr-my-documents">
        <h3 class="sulayr-documents-group-title" id="sulayr-my-documents"><?php esc_html_e( 'Mis documentos', SULAYR_TEXTDOMAIN ); ?></h3>
        <?php if ( empty( $documents ) ) : ?>
            <p class="sulayr-documents-empty"><?php esc_html_e( 'Todavía no has subido ningún documento.', SULAYR_TEXTDOMAIN ); ?></p>
        <?php else : ?>
            <ul class="sulayr-documents-list">
                <?php foreach ( $documents as $document ) : ?>
                    <li class="sulayr-document">
                        <span class="sulayr-document-type sulayr-document-type--<?php echo esc_attr( $document->ext ); ?>" aria-hidden="true"><?php echo esc_html( 'pdf' === $document->ext ? 'PDF' : 'IMG' ); ?></span>
                        <div class="sulayr-document-body">
                            <h4 class="sulayr-document-title"><?php echo esc_html( $document->title ); ?></h4>
                            <p class="sulayr-document-meta"><?php echo esc_html( MemberDocuments::describe( $document ) ); ?></p>
                        </div>
                        <a class="sulayr-document-action button" href="<?php echo esc_url( MemberDocumentsAccount::url( (int) $document->id ) ); ?>" target="_blank" rel="noopener">
                            <?php esc_html_e( 'Abrir', SULAYR_TEXTDOMAIN ); ?>
                            <span class="screen-reader-text"><?php echo esc_html( sprintf( __( '%s (se abre en una pestaña nueva)', SULAYR_TEXTDOMAIN ), $document->title ) ); ?></span>
                        </a>
                        <form method="post" class="sulayr-my-document-delete" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( '¿Borrar este documento? El club tampoco podrá verlo y no se puede deshacer.', SULAYR_TEXTDOMAIN ) ) ); ?>);">
                            <?php wp_nonce_field( MemberDocumentsAccount::DELETE_ACTION . '_' . (int) $document->id, '_wpnonce', true ); ?>
                            <input type="hidden" name="<?php echo esc_attr( MemberDocumentsAccount::DELETE_ACTION ); ?>" value="1">
                            <input type="hidden" name="document_id" value="<?php echo (int) $document->id; ?>">
                            <button type="submit" class="sulayr-document-action button">
                                <?php esc_html_e( 'Borrar', SULAYR_TEXTDOMAIN ); ?>
                                <span class="screen-reader-text"><?php echo esc_html( $document->title ); ?></span>
                            </button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="sulayr-documents-group" aria-labelledby="sulayr-my-documents-add">
        <h3 class="sulayr-documents-group-title" id="sulayr-my-documents-add"><?php esc_html_e( 'Subir un documento', SULAYR_TEXTDOMAIN ); ?></h3>
        <?php if ( $is_full ) : ?>
            <p><?php echo esc_html( sprintf( __( 'Ya tienes %d documentos, el máximo. Borra alguno para subir otro.', SULAYR_TEXTDOMAIN ), MemberDocuments::MAX_PER_MEMBER ) ); ?></p>
        <?php elseif ( empty( $givers ) ) : ?>
            <p><?php esc_html_e( 'Tienes menos de 14 años y tu ficha no tiene tutor. Escribe al club para añadirlo y podréis subir documentos.', SULAYR_TEXTDOMAIN ); ?></p>
        <?php else : ?>
            <form method="post" enctype="multipart/form-data" class="sulayr-my-documents-form">
                <?php wp_nonce_field( MemberDocumentsAccount::UPLOAD_ACTION ); ?>
                <input type="hidden" name="<?php echo esc_attr( MemberDocumentsAccount::UPLOAD_ACTION ); ?>" value="1">

                <p class="sulayr-my-documents-visibility"><strong><?php esc_html_e( 'Solo podréis ver los documentos que subas tú y los gestores del club.', SULAYR_TEXTDOMAIN ); ?></strong> <?php esc_html_e( 'Ningún otro socio tendrá acceso.', SULAYR_TEXTDOMAIN ); ?></p>

                <p>
                    <label for="sulayr-document-title"><?php esc_html_e( 'Título', SULAYR_TEXTDOMAIN ); ?></label>
                    <input type="text" class="form-control" id="sulayr-document-title" name="title" maxlength="<?php echo (int) MemberDocuments::MAX_TITLE; ?>" placeholder="<?php esc_attr_e( 'Prueba médico-deportiva 2027', SULAYR_TEXTDOMAIN ); ?>" required>
                </p>
                <p>
                    <label for="sulayr-document-file"><?php esc_html_e( 'Archivo', SULAYR_TEXTDOMAIN ); ?></label>
                    <input type="file" class="form-control" id="sulayr-document-file" name="document" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" aria-describedby="sulayr-document-help" required>
                    <span class="sulayr-my-documents-help" id="sulayr-document-help"><?php echo esc_html( sprintf( __( 'PDF, JPG o PNG, %s como máximo. Si es una prueba médico-deportiva, basta con el certificado de apto: no hace falta el informe completo.', SULAYR_TEXTDOMAIN ), size_format( MemberDocuments::max_upload_bytes() ) ) ); ?></span>
                </p>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="sulayr-document-accepted" name="accepted" value="1" required>
                    <label class="form-check-label" for="sulayr-document-accepted"><?php echo esc_html( $consent ); ?></label>
                </div>
                <?php if ( [ MemberConsents::BY_MEMBER ] !== $givers ) : ?>
                    <p>
                        <label for="sulayr-document-by"><?php esc_html_e( 'Lo acepta:', SULAYR_TEXTDOMAIN ); ?></label>
                        <select class="form-select" id="sulayr-document-by" name="given_by">
                            <?php foreach ( $givers as $giver ) : ?>
                                <option value="<?php echo esc_attr( $giver ); ?>"><?php echo esc_html( MemberConsents::BY_GUARDIAN === $giver ? sprintf( __( 'El tutor (%s)', SULAYR_TEXTDOMAIN ), $guardian ) : __( 'El socio o la socia', SULAYR_TEXTDOMAIN ) ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                <?php endif; ?>
                <div class="sulayr-my-documents-privacy"><?php echo wp_kses_post( wpautop( $privacy ) ); ?></div>

                <p><button type="submit" class="button"><?php esc_html_e( 'Subir documento', SULAYR_TEXTDOMAIN ); ?></button></p>
            </form>
        <?php endif; ?>
    </section>
</div>
