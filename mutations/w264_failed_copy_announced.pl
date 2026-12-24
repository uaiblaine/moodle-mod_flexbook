# W264_failed_copy_announced: a link that was not copied is announced as copied.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~await getString('linknotcopied', 'mod_flexbook')~;
    $to = q~'Link copied to clipboard'~;
}
s/\Q$from\E/$to/;
