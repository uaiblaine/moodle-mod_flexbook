# W229_page_links_undecoded: the links of the pages keep the token of the backup.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            ['content', 'advanced', 'text1', 'text2', 'text3', 'iframeurl', 'char1', 'char2', 'char3'],~;
    $to = q~            ['advanced'],~;
}
s/\Q$from\E/$to/;
