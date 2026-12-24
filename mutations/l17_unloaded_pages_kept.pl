# L17_unloaded_pages_kept: the pages of a content type that did not load stay in the book.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~
    dropUnloadedPages();
~;
    $to = q~
~;
}
s/\Q$from\E/$to/;
