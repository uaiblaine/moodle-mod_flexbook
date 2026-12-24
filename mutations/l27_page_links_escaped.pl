# L27_page_links_escaped: the links in the instructions of a page stay with the original course.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~new backup_flexbook_json_element('advanced')~;
    $to = q~'advanced'~;
}
s/\Q$from\E/$to/;
