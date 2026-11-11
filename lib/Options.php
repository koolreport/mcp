<?php
/**
 * Widget options for the checker: each installed package's koolreport-options.json (generated from the widget
 * source and the documentation) gives the options its classes read. A widget or process created with a literal
 * array (Widget::create(array(...)), new Process(array(...)), Process::process(array(...))) is checked for keys
 * it does not read: KoolReport ignores them, so a typo
 * silently changes the output (a warning). A literal value is checked against the option's verifiedType only (a
 * warning): the kinds of value the code works with, checked by reading it. Documented types are not used: they are
 * too narrow (Table's "paging" is documented as an array, and true works), measured on 1,347 passing eval replies.
 *
 * A class marked "open" (it uses its params as a whole) is never checked for unknown keys, and neither are its
 * subclasses.
 */

/**
 * The option files of the installed packages
 *
 * @param string $root The vendor/koolreport (or dev tree) directory
 *
 * @return array lower class name => [name, parent, traits, open, options]
 */
function koolreport_option_sets($root)
{
    $sets = array();
    foreach (glob(rtrim($root, "/") . "/*/koolreport-options.json") as $file) {
        $data = json_decode(file_get_contents($file), true);
        if (!isset($data["classes"]) || !is_array($data["classes"])) {
            continue;
        }
        foreach ($data["classes"] as $name => $c) {
            $c["name"] = $name;
            $sets[strtolower($name)] = $c;
        }
    }
    return $sets;
}

/**
 * A class's full option set: its own options, its parents' and its traits'
 *
 * @return array|null array(options: key => entry, open: bool); null when the class is not in any option file
 */
function koolreport_class_options($sets, $class)
{
    $lower = strtolower(ltrim($class, "\\"));
    if (!isset($sets[$lower])) {
        return null;
    }
    $options = array();
    $open = false;
    $seen = array();
    $queue = array($lower);
    while ($queue) {
        $c = array_shift($queue);
        if (isset($seen[$c]) || !isset($sets[$c])) {
            continue;
        }
        $seen[$c] = true;
        $open = $open || !empty($sets[$c]["open"]);
        $options += (array) $sets[$c]["options"];
        foreach (array_merge(isset($sets[$c]["parent"]) ? array($sets[$c]["parent"]) : array(), isset($sets[$c]["traits"]) ? $sets[$c]["traits"] : array()) as $next) {
            $queue[] = strtolower($next);
        }
    }
    return array("options" => $options, "open" => $open);
}

/**
 * Findings for widgets created with a literal array in the given PHP files
 *
 * @param array $files file name => contents
 * @param array $sets  From koolreport_option_sets()
 *
 * @return array Findings: [file, line, level, rule, message]
 */
function koolreport_check_options($files, $sets)
{
    if (!$sets) {
        return array();
    }
    $nameTokens = array(T_STRING, T_NS_SEPARATOR);
    foreach (array("T_NAME_QUALIFIED", "T_NAME_FULLY_QUALIFIED") as $t) {
        if (defined($t)) {
            $nameTokens[] = constant($t);
        }
    }
    $findings = array();
    foreach ($files as $file => $source) {
        $tokens = array_values(array_filter(token_get_all($source), function ($t) {
            return !is_array($t) || !in_array($t[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
        }));
        // Imports: use koolreport\...\Table [as T];
        $imports = array();
        if (preg_match_all('/^\s*use\s+\\\\?([\w\\\\]+)(?:\s+as\s+(\w+))?\s*;/mi', $source, $m, PREG_SET_ORDER)) {
            foreach ($m as $u) {
                $alias = isset($u[2]) && $u[2] !== "" ? $u[2] : substr($u[1], strrpos("\\" . $u[1], "\\"));
                $imports[strtolower($alias)] = $u[1];
            }
        }
        $count = count($tokens);
        for ($i = 2; $i < $count - 2; $i++) {
            $name = "";
            if (is_array($tokens[$i]) && $tokens[$i][0] === T_NEW) {
                // new Name(...)
                for ($j = $i + 1; $j < $count && is_array($tokens[$j]) && in_array($tokens[$j][0], $nameTokens, true); $j++) {
                    $name .= $tokens[$j][1];
                }
                $paren = $j;
            } elseif (is_array($tokens[$i]) && $tokens[$i][0] === T_STRING && in_array(strtolower($tokens[$i][1]), array("create", "process"), true)
                && is_array($tokens[$i - 1]) && $tokens[$i - 1][0] === T_DOUBLE_COLON) {
                // Name::create(...) or Name::process(...)
                for ($j = $i - 2; $j >= 0 && is_array($tokens[$j]) && in_array($tokens[$j][0], $nameTokens, true); $j--) {
                    $name = $tokens[$j][1] . $name;
                }
                $paren = $i + 1;
            } else {
                continue;
            }
            if (!isset($tokens[$paren]) || $tokens[$paren] !== "(") {
                continue;
            }
            if ($name === "" || strpos($name, "\\") === false && !isset($imports[strtolower($name)])) {
                continue;   // static, self, or a class we cannot resolve
            }
            $class = strpos($name, "\\") === 0 || stripos($name, "koolreport\\") === 0 ? ltrim($name, "\\") : null;
            if ($class === null) {
                $first = strtolower(strtok($name, "\\"));
                if (!isset($imports[$first])) {
                    continue;
                }
                $class = $imports[$first] . substr($name, strlen($first));
            }
            $resolved = koolreport_class_options($sets, $class);
            if ($resolved === null) {
                continue;
            }
            // The first argument must be a literal array: array( ... ) or [ ... ]
            $k = $paren + 1;
            if (is_array($tokens[$k]) && $tokens[$k][0] === T_ARRAY && isset($tokens[$k + 1]) && $tokens[$k + 1] === "(") {
                $k += 2;
                $close = ")";
            } elseif ($tokens[$k] === "[") {
                $k += 1;
                $close = "]";
            } else {
                continue;
            }
            // The last two parts of the name: google\Table and koolphp\Table are different widgets
            $short = implode("\\", array_slice(explode("\\", $class), -2));
            foreach (koolreport_array_entries($tokens, $k, $close) as $entry) {
                list($key, $line, $kind) = $entry;
                if (isset($resolved["options"][$key]["verifiedType"])) {
                    $o = $resolved["options"][$key];
                    if (!koolreport_value_fits($kind, $o["verifiedType"])) {
                        $labels = array("string" => "a string", "number" => "a number", "true" => "true", "false" => "false", "array" => "an array", "callable" => "a function");
                        $findings[] = array("file" => $file, "line" => $line, "level" => "warning", "rule" => "option-type",
                            "message" => "$short option \"$key\" takes {$o["verifiedType"]}, not {$labels[$kind]}." . (isset($o["typeNote"]) ? " {$o["typeNote"]}" : ""));
                    }
                    continue;
                }
                if (isset($resolved["options"][$key]) || $resolved["open"]) {
                    continue;
                }
                $best = null;
                $bestDistance = 3;
                foreach (array_keys($resolved["options"]) as $known) {
                    $d = levenshtein(strtolower($key), strtolower($known));
                    if ($d < $bestDistance) {
                        $best = $known;
                        $bestDistance = $d;
                    }
                }
                $findings[] = array("file" => $file, "line" => $line, "level" => "warning", "rule" => "unknown-option",
                    "message" => "$short has no option \"$key\"; KoolReport ignores it." . ($best !== null ? " Did you mean \"$best\"?" : ""));
            }
        }
    }
    return $findings;
}

/**
 * Whether a literal value of the given kind fits a verified type (kinds as koolreport_array_entries gives them)
 *
 * @param string $kind string, number, true, false, array, callable or other (not judged)
 * @param string $type Kinds joined with |: string, number, bool, true, false, array, callable
 */
function koolreport_value_fits($kind, $type)
{
    $parts = explode("|", $type);
    return $kind === "other" || in_array($kind, $parts, true)
        || in_array($kind, array("true", "false"), true) && in_array("bool", $parts, true)
        || $kind === "string" && in_array("callable", $parts, true);   // a function name
}

/**
 * The string keys of a literal array, with the line and the kind of each value
 *
 * @param array  $tokens Tokens without whitespace and comments
 * @param int    $k      First token after the opening bracket
 * @param string $close  ")" or "]"
 *
 * @return array List of array(key, line, kind): kind is string, number, true, false, array, callable or other
 */
function koolreport_array_entries($tokens, $k, $close)
{
    $entries = array();
    $depth = 0;
    $count = count($tokens);
    for (; $k < $count; $k++) {
        $t = $tokens[$k];
        // "{$x}" in a string opens with a token and closes with a plain "}"
        if (in_array($t, array("(", "[", "{"), true) || is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true)) {
            $depth++;
            continue;
        }
        if (in_array($t, array(")", "]", "}"), true)) {
            if ($depth === 0) {
                break;
            }
            $depth--;
            continue;
        }
        if ($depth !== 0 || !is_array($t) || $t[0] !== T_CONSTANT_ENCAPSED_STRING || !isset($tokens[$k + 2])
            || !is_array($tokens[$k + 1]) || $tokens[$k + 1][0] !== T_DOUBLE_ARROW) {
            continue;
        }
        $key = stripcslashes(substr($t[1], 1, -1));
        $v = $tokens[$k + 2];
        $next = isset($tokens[$k + 3]) ? $tokens[$k + 3] : null;
        $ends = in_array($next, array(",", $close), true);
        if (is_array($v) && $v[0] === T_ARRAY || $v === "[") {
            $kind = "array";
        } elseif (is_array($v) && in_array($v[0], array(T_FUNCTION, defined("T_FN") ? constant("T_FN") : -1), true)) {
            $kind = "callable";
        } elseif ($ends && is_array($v) && $v[0] === T_CONSTANT_ENCAPSED_STRING) {
            $kind = "string";
        } elseif ($ends && is_array($v) && in_array($v[0], array(T_LNUMBER, T_DNUMBER), true)) {
            $kind = "number";
        } elseif ($ends && is_array($v) && $v[0] === T_STRING && in_array(strtolower($v[1]), array("true", "false"), true)) {
            $kind = strtolower($v[1]);
        } else {
            $kind = "other";   // a variable, a call, an expression: not judged
        }
        $entries[] = array($key, $t[2], $kind);
    }
    return $entries;
}
