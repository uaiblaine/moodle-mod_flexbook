# A_create_check_unrouted: The existence check before the completion insert reads past the primary.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~           already has one, and the create path then mints the duplicate the lock exists to prevent. */
        $record = self::read_progress_from_primary($cmid, $userid);~;
    $to = q~           already has one, and the create path then mints the duplicate the lock exists to prevent. */
        $record = $GLOBALS['DB']->get_record('flexbook_completion', ['cmid' => $cmid, 'userid' => $userid]);~;
}
s/\Q$from\E/$to/;
