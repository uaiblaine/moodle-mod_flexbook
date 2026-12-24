# W249_chapter_page_not_a_button: a page of the chapter list takes no focus.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~<button type="button" class="fb-chapter-item~;
    $to = q~<span class="fb-chapter-item~;
}
s/\Q$from\E/$to/;
