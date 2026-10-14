# K_ws_update_state_unpinned: The reached-the-end beacon lets core compare against a replica copy of the stored state.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                        if (util::uses_read_replica()) {
                            util::pin_tables_to_primary('flexbook_completion', 'course_modules_completion');
                        }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
