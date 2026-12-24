# W245_refused_page_kept: a page whose place was refused is kept.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~self::delete_item($item->id, $item->cmid, \context_module::instance($item->cmid)->id);~;
    $to = q~clearstatcache();~;
}
s/\Q$from\E/$to/;
