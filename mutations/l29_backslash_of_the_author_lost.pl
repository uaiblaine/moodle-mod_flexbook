# L29_backslash_of_the_author_lost: a backslash before a slash is taken for its escape.
s/preg_replace\([^\n]*, \$value\) \?\? \$value;/str_replace('\\\/', '\/', \$value);/;
