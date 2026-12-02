<?php

class CRP_Relations {

	private $relations_from = array();
	private $relations_to = array();

    public function __construct()
    {
        add_filter( 'is_protected_meta', array( $this, 'protect_relation_meta' ), 10, 3 );
    }

    public function protect_relation_meta( $protected, $meta_key, $meta_type ) {
        return $protected || ( ( 'post' === $meta_type || '' === $meta_type ) && in_array( strtolower( $meta_key ), array( 'crp_relations_from', 'crp_relations_to' ), true ) );
    }

    public function add_relation( $base_id, $target_id, $from, $to )
    {
        $base = get_post( $base_id );
        $target = get_post( $target_id );

        if( $base_id !== $target_id && is_object( $base ) && is_object( $target ) ) {
            $base_data = $this->get_data( $base );
            $target_data = $this->get_data( $target );

            // Current Relations
            $base_relations_from = $this->get_from( $base_id );
            $base_relations_to = $this->get_to( $base_id );
            $target_relations_from = $this->get_from( $target_id );
            $target_relations_to = $this->get_to( $target_id );

            if( $from ) {
                $base_relations_from[$target_id] = $target_data;
                $target_relations_to[$base_id] = $base_data;

                $this->update_to( $target_id, $target_relations_to );
                $this->update_from( $base_id, $base_relations_from );
            }

            if( $to ) {
                // Default order to last item.
                $target_data['order'] = count( $base_relations_to );

                $base_relations_to[$target_id] = $target_data;
                $target_relations_from[$base_id] = $base_data;

                $this->update_to( $base_id, $base_relations_to );
                $this->update_from( $target_id, $target_relations_from );
            }
        }
    }

    public function remove_relation( $base_id, $target_id, $from, $to )
    {
        $base = get_post( $base_id );

        if( $base_id !== $target_id && is_object( $base ) ) {

            // Current Relations
            $base_relations_from = CustomRelatedPosts::get()->relations_from( $base_id );
            $base_relations_to = CustomRelatedPosts::get()->relations_to( $base_id );

            if( $from ) {
                unset( $base_relations_from[$target_id] );
                $this->update_from( $base_id, $base_relations_from );
            }

            if( $to ) {
                unset( $base_relations_to[$target_id] );
                $this->update_to( $base_id, $base_relations_to );
            }

            // Remove target (if still exists).
            $target = get_post( $target_id );

            if ( is_object( $target ) ) {
                $target_relations_from = CustomRelatedPosts::get()->relations_from( $target_id );
                $target_relations_to = CustomRelatedPosts::get()->relations_to( $target_id );

                if( $from ) {
                    unset( $target_relations_to[$base_id] );
                    $this->update_to( $target_id, $target_relations_to );
                }
    
                if( $to ) {
                    unset( $target_relations_from[$base_id] );
                    $this->update_from( $target_id, $target_relations_from );
                }
            }
        }
    }

    public function set_order( $base_id, $order )
    {
        $base = get_post( $base_id );

        if( is_object( $base ) ) {
            $base_relations_to = $this->get_to( $base_id );
            $ordered_relations = array();

            $index = 0;
            foreach ( $order as $id ) {
                if ( isset( $base_relations_to[ $id ] ) ) {
                    $ordered_relations[ $id ] = $base_relations_to[ $id ];
                    $ordered_relations[ $id ]['order'] = $index;
                    $index++;
                }
            }

            // Set max order, if anything is missing.
            foreach ( $base_relations_to as $id => $relation ) {
                if ( ! isset( $ordered_relations[ $id ] ) ) {
                    $ordered_relations[ $id ] = $relation;
                    $ordered_relations[ $id ]['order'] = $index;
                    $index++;
                }
            }

            $this->update_to( $base_id, $ordered_relations );
        }
    }

    public function get_data( $post, $cached_excerpt = null )
    {
        if( !is_object( $post ) ) $post = get_post( $post );

        // Get author information
        $author_id = $post->post_author;
        $author_name = get_the_author_meta( 'display_name', $author_id );
        $author_url = get_author_posts_url( $author_id );

        // Get excerpt - use manual excerpt if available, otherwise generate from content
        if ( ! empty( $post->post_excerpt ) ) {
            $excerpt = $post->post_excerpt;
        } elseif ( is_string( $cached_excerpt ) ) {
            $excerpt = wp_strip_all_tags( $cached_excerpt );
        } else {
            $excerpt_length = CustomRelatedPosts::setting( 'template_excerpt_length' );
            $excerpt = wp_trim_words( $post->post_content, $excerpt_length, '...' );
        }

        return array(
            'id' => $post->ID,
            'title' => $post->post_title,
            'permalink' => get_permalink( $post ),
            'status' => $post->post_status,
            'date' => $post->post_date,
            'author_id' => $author_id,
            'author_name' => $author_name,
            'author_url' => $author_url,
            'excerpt' => $excerpt,
        );
    }

    public function get_from( $post_id )
    {
        if ( ! isset( $this->relations_from[ $post_id ] ) ) {
            $relations = get_post_meta( $post_id, 'crp_relations_from', true );
            $this->relations_from[ $post_id ] = $this->maybe_update_cached_relations( $relations );
        }

        return $this->relations_from[ $post_id ];
    }

    public function get_to( $post_id )
    {
        if ( ! isset( $this->relations_to[ $post_id ] ) ) {
            $relations = get_post_meta( $post_id, 'crp_relations_to', true );
            $this->relations_to[ $post_id ] = $this->maybe_update_cached_relations( $relations );
        }

        return $this->relations_to[ $post_id ];
    }

    public function update_from( $post_id, $relations )
    {
        $this->save_relations( $post_id, 'crp_relations_from', $relations );
        $this->relations_from[ $post_id ] = $relations;
    }

    public function update_to( $post_id, $relations )
    {
        $this->save_relations( $post_id, 'crp_relations_to', $relations );
        $this->relations_to[ $post_id ] = $relations;
    }

    private function save_relations( $post_id, $key, $relations ) {
        // update_post_meta() removes slashes. Preserve both literal text and numeric types.
        array_walk_recursive( $relations, function ( &$value ) {
            if ( is_string( $value ) ) {
                $value = addslashes( $value );
            }
        } );
        update_post_meta( $post_id, $key, $relations );
    }

    public function maybe_update_cached_relations( $relations, $refresh = false ) {
        $updated_relations = array();
        if ( ! is_array( $relations ) || ! $relations ) {
            return $updated_relations;
        }

        $refresh = $refresh || ! CustomRelatedPosts::setting( 'cache_relations' );
        $ids = array_filter( array_keys( $relations ), function ( $id ) {
            return is_int( $id ) && $id > 0;
        } );
        $uses_categories = false !== strpos( (string) get_option( 'permalink_structure' ), '%category%' );
        _prime_post_caches( $ids, $uses_categories, false );
        $posts = array_filter( array_map( 'get_post', $ids ) );
        cache_users( array_unique( wp_list_pluck( $posts, 'post_author' ) ) );

        foreach ( $posts as $post ) {
            $id = $post->ID;
            $relation = $relations[ $id ];
            if ( ! is_array( $relation ) ) {
                continue;
            }

            $order = isset( $relation['order'] ) && is_numeric( $relation['order'] ) ? (int) $relation['order'] : 0;
            // Only the generated excerpt can be reused. Links, titles and visibility come from the post.
            $cached_excerpt = ! $refresh && isset( $relation['excerpt'] ) ? $relation['excerpt'] : null;
            $relation = $this->get_data( $post, $cached_excerpt );
            $relation['order'] = $order;
            $updated_relations[ $id ] = $relation;
        }

        return $updated_relations;
    }

    public function get_posts_with_relations_count() {
        global $wpdb;
        
        $count = $wpdb->get_var( "
            SELECT COUNT(DISTINCT post_id) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key IN ('crp_relations_from', 'crp_relations_to')
        " );
        
        return intval( $count );
    }

    public function get_posts_with_relations_batch( $offset = 0, $limit = 10 ) {
        global $wpdb;
        
        $post_ids = $wpdb->get_col( $wpdb->prepare( "
            SELECT DISTINCT post_id 
            FROM {$wpdb->postmeta} 
            WHERE meta_key IN ('crp_relations_from', 'crp_relations_to')
            ORDER BY post_id
            LIMIT %d OFFSET %d
        ", $limit, $offset ) );
        
        return array_map( 'intval', $post_ids );
    }

    public function update_permalinks_batch( $post_ids ) {
        $updated_count = 0;
        
        foreach ( $post_ids as $post_id ) {
            $updated = false;
            
            foreach ( array( 'crp_relations_from', 'crp_relations_to' ) as $key ) {
                $relations = get_post_meta( $post_id, $key, true );
                if ( ! is_array( $relations ) || ! $relations ) {
                    continue;
                }

                $refreshed = $this->maybe_update_cached_relations( $relations, true );
                if ( $refreshed !== $relations ) {
                    if ( 'crp_relations_from' === $key ) {
                        $this->update_from( $post_id, $refreshed );
                    } else {
                        $this->update_to( $post_id, $refreshed );
                    }
                    $updated = true;
                }
            }

            if ( $updated ) {
                $updated_count++;
            }
        }
        
        return $updated_count;
    }

}
