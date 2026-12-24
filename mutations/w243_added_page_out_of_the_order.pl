# W243_added_page_out_of_the_order: a page added with the form waits for the browser to order it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\mod_flexbook\util::place_new_item($fromform);~;
    $to = q~clearstatcache();~;
}
s/\Q$from\E/$to/;
