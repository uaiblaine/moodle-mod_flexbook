# W247_unlisted_page_hidden: the player drops a page the order does not name.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~ordered.concat(annotations.filter(x => !ordered.includes(x)).sort((a, b) => a.id - b.id))~;
    $to = q~ordered~;
}
s/\Q$from\E/$to/;
