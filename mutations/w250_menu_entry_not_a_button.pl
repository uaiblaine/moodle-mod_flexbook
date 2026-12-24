# W250_menu_entry_not_a_button: an entry of the editor's page menu takes no focus.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~<button type="button" class="dropdown-item moveup">~;
    $to = q~<div class="dropdown-item moveup">~;
}
s/\Q$from\E/$to/;
