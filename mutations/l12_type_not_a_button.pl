# L12_type_not_a_button: a content type of the editor's list is no button.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~<button type="button" class="iv-plain-button iv-font-weight-bold contenttype-title">~;
    $to = q~<button class="iv-plain-button iv-font-weight-bold">~;
}
s/\Q$from\E/$to/;
