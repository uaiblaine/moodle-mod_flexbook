# B_cached_items_unrouted: The fb_items cache is filled from whatever the replica answers.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $items = self::read_from_primary(
                function () use ($DB, $cmid) {
                    return array_values($DB->get_records('flexbook_items', ['cmid' => $cmid]));
                },
                'flexbook_items'
            );~;
    $to = q~            $items = array_values($DB->get_records('flexbook_items', ['cmid' => $cmid]));~;
}
s/\Q$from\E/$to/;
