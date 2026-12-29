<?php
/**
 * The list of questions on the "Review Q&As" screen (qa-review.php).
 */

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

class Bitesmart_QA_Review_List_Table extends WP_List_Table {
    private $filters;

    public function __construct( $filters ) {
        $this->filters = $filters;
        parent::__construct( array(
            'singular' => 'qa-review',
            'plural'   => 'qa-reviews',
            'ajax'     => false,
        ) );
    }

    public function get_columns() {
        return array( 'question' => __( 'Question', 'custom-blocks' ) )
            + bitesmart_qa_review_checks()
            + array( 'note' => __( 'Latest note', 'custom-blocks' ) );
    }

    protected function get_sortable_columns() {
        $sortable = array( 'question' => array( 'question', false, '', '', 'asc' ) );
        foreach ( array_keys( bitesmart_qa_review_checks() ) as $check ) {
            $sortable[ $check ] = array( $check, false );
        }
        $sortable['note'] = array( 'note', true ); // newest first
        return $sortable;
    }

    /** @param array $items From bitesmart_qa_review_items(), already filtered and sorted. */
    public function show( $items ) {
        $this->items           = $items;
        $this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'question' );
        $this->display();
    }

    // No bulk actions and only one page, so nothing goes above or below.
    protected function display_tablenav( $which ) {}

    public function no_items() {
        esc_html_e( 'No questions match. Try choosing "Everything" above.', 'custom-blocks' );
    }

    public function column_question( $item ) {
        $post  = $item['post'];
        $title = '' === trim( $post->post_title ) ? __( '(no question typed yet)', 'custom-blocks' ) : get_the_title( $post );
        $url   = bitesmart_qa_review_url( $this->filters + array( 'entry' => $post->ID ) );

        $html = '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></strong>';
        if ( 'publish' !== $post->post_status ) {
            $html .= ' <span class="post-state">' . esc_html( get_post_status_object( $post->post_status )->label ) . '</span>';
        }
        return $html;
    }

    public function column_note( $item ) {
        if ( ! $item['note'] ) {
            return '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'No notes', 'custom-blocks' ) . '</span>';
        }
        return esc_html( wp_html_excerpt( $item['note']->post_content, 120, '…' ) )
            . '<br><small>' . esc_html( bitesmart_qa_review_byline( $item['note'] ) ) . '</small>';
    }

    /** The three checks. */
    public function column_default( $item, $column_name ) {
        $check = $item['checks'][ $column_name ];
        $html  = bitesmart_qa_review_status_badge( $check['status'] );
        if ( $check['changed'] ) {
            $html .= ' <span class="qa-review-status is-changed">' . esc_html__( 'Changed since', 'custom-blocks' ) . '</span>';
        }
        if ( $check['review'] ) {
            $html .= '<br><small>' . esc_html( bitesmart_qa_review_byline( $check['review'] ) ) . '</small>';
        }
        return $html;
    }
}

function bitesmart_render_qa_review_list() {
    $filters  = bitesmart_qa_review_filters();
    $items    = bitesmart_qa_review_items( $filters );
    $matching = array_filter( $items, function ( $item ) use ( $filters ) {
        return bitesmart_qa_review_matches( $item, $filters );
    } );
    ?>
    <h1><?php esc_html_e( 'Review Q&As', 'custom-blocks' ); ?></h1>
    <?php bitesmart_qa_review_notice(); ?>
    <p><?php esc_html_e( 'Choose what you are checking for, then click a question to read it and mark it.', 'custom-blocks' ); ?></p>

    <ul class="qa-review-progress">
        <?php
        foreach ( bitesmart_qa_review_checks() as $key => $name ) {
            $done = count( array_filter( $items, function ( $item ) use ( $key ) {
                return BITESMART_QA_REVIEWED === $item['checks'][ $key ]['status'];
            } ) );
            echo '<li>' . esc_html( sprintf(
                /* translators: 1: check name, 2: number reviewed, 3: number of questions */
                __( '%1$s: %2$d of %3$d reviewed', 'custom-blocks' ),
                $name,
                $done,
                count( $items )
            ) ) . '</li>';
        }
        ?>
    </ul>

    <form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="qa-review-filters">
        <input type="hidden" name="post_type" value="qa_entry">
        <input type="hidden" name="page" value="<?php echo esc_attr( BITESMART_QA_REVIEW_PAGE ); ?>">
        <?php foreach ( array_intersect_key( $filters, array( 'orderby' => 1, 'order' => 1 ) ) as $name => $value ) : ?>
            <input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
        <?php endforeach; ?>

        <div>
            <label for="qa-review-check"><?php esc_html_e( 'Check:', 'custom-blocks' ); ?></label>
            <select id="qa-review-check" name="check">
                <option value=""><?php esc_html_e( 'Any', 'custom-blocks' ); ?></option>
                <?php foreach ( bitesmart_qa_review_checks() as $key => $name ) : ?>
                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['check'] ?? '', $key ); ?>><?php echo esc_html( $name ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="qa-review-show"><?php esc_html_e( 'Show:', 'custom-blocks' ); ?></label>
            <select id="qa-review-show" name="show">
                <?php foreach ( bitesmart_qa_review_show_options() as $key => $name ) : ?>
                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['show'] ?? '', $key ); ?>><?php echo esc_html( $name ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="button button-primary"><?php esc_html_e( 'Show questions', 'custom-blocks' ); ?></button>
    </form>

    <h2 class="qa-review-count">
        <?php
        echo esc_html( sprintf(
            /* translators: 1: number shown, 2: number of questions */
            __( 'Showing %1$d of %2$d questions', 'custom-blocks' ),
            count( $matching ),
            count( $items )
        ) );
        ?>
    </h2>
    <?php
    ( new Bitesmart_QA_Review_List_Table( $filters ) )->show( $matching );
}
