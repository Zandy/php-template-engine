# Loop Directive Complete Feature Documentation

## I. Basic Syntax Forms (6 forms)

### 1. Forms with key and value (4 forms)

#### Form 1: `<!--{loop $arr AS $key => $value}-->`
```html
<!--{loop $users AS $key => $user}-->
    <p>Key: {$key}, Value: {$user['name']}</p>
<!--{/loop}-->
```

#### Form 2: `<!--{loop $arr AS $key $value}-->`
```html
<!--{loop $users AS $key $user}-->
    <p>Key: {$key}, Value: {$user['name']}</p>
<!--{/loop}-->
```

#### Form 3: `<!--{loop $arr $key => $value}-->`
```html
<!--{loop $users $key => $user}-->
    <p>Key: {$key}, Value: {$user['name']}</p>
<!--{/loop}-->
```

#### Form 4: `<!--{loop $arr $key $value}-->`
```html
<!--{loop $users $key $user}-->
    <p>Key: {$key}, Value: {$user['name']}</p>
<!--{/loop}-->
```

### 2. Forms without a key (2 forms)

#### Form 5: `<!--{loop $arr AS $value}-->`
```html
<!--{loop $items AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

#### Form 6: `<!--{loop $arr $value}-->`
```html
<!--{loop $items $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

## II. Core Features

### 1. Automatic array checks
- The data-source expression is evaluated once and then materialized into a "key/value pair list": arrays are used as-is; Traversables are converted to a pair list (generators with duplicate keys lose no elements)
- Values that are neither arrays nor Traversables (scalars / null) materialize to an empty array — no error, the loop body is skipped and the loop-else branch runs
- The loop body is not executed when the collection is empty

### 2. Automatic loop information object ($_zpte_loop)
- **Provided automatically**: no need to specify a name parameter manually
- **Unified interface**: all loops use the `$_zpte_loop` object
- **Nesting support**: access the parent loop through `$_zpte_loop->parent`
- **Naming note**: the loop metadata variable is `$_zpte_loop` (the legacy
  `$_zte_loop` was removed in v1.20.1 — existing templates should switch to
  the canonical name)

### 3. Loop index information
- `$_zpte_loop->index` - current index (starting from 0)
- `$_zpte_loop->iteration` - current iteration number (starting from 1)
- `$_zpte_loop->length` - total array length
- `$_zpte_loop->first` - whether this is the first element (boolean)
- `$_zpte_loop->last` - whether this is the last element (boolean)
- `$_zpte_loop->even` - whether this is an even index (boolean, for alternating styles)
- `$_zpte_loop->odd` - whether this is an odd index (boolean, for alternating styles)
- `$_zpte_loop->remaining` - number of remaining iterations
- `$_zpte_loop->parent` - parent loop object (for nested loops; null at the outermost level)

### 4. Nested loop support
- Multiple levels of nested loops are supported
- An object stack structure manages nested loops
- Each loop level has its own independent loop object
- Access outer loop information through `$_zpte_loop->parent`

### 5. loop-else branch
- The else branch is executed when the collection is empty
- Syntax: `<!--{loop-else}-->`
- **Restriction**: the else branch runs outside the loop and cannot use
  `<!--{break}-->`/`<!--{continue}-->` to leave the loop itself (exact forms only —
  `continue N`/`break N` are kept literally without a diagnostic; compile-time diagnostic
  when no outer loop/switch is available; jumping an outer loop/switch is unaffected);
  loops or switches emitted by plugins or `<!--{php}-->` blocks are not covered by this
  check — use native PHP statements there (e.g. `break;` inside a php block)
- Must come before `<!--{/loop}-->`
- The empty state is judged by **zero iterations**: both an empty array and an empty Traversable (an iterator with zero elements) take the else branch
- In deep nesting the else belongs to the nearest unclosed loop of the same family (wrong attachment is intercepted at compile time with ZPTE105);
  reference-iteration forms (`as &$v` / `as $k => &$v`) share the same empty-state semantics — see "Loop else Semantics" in syntax.en.md
- **The three loop empty-state siblings** (unified semantics since v1.19.0): `<!--{loop-else}-->` /
  `<!--{foreach-else}-->` / `<!--{for-else}-->` are all "loop empty-state branches" —
  for `for`, the empty state means the loop condition is false from the start (the body never ran).
  Historically `for-else` was treated as an "end-of-loop marker" that emitted its body
  unconditionally after the loop; that was an implementation defect and has been fixed

  ```html
  <!--{loop $rows AS $r}-->L<!--{loop-else}-->empty<!--{/loop}-->
  <!--{foreach $rows as $r}-->F<!--{foreach-else}-->empty<!--{/foreach}-->
  <!--{for $i = 0; $i < count($rows); $i++}-->O<!--{for-else}-->empty<!--{/for}-->
  <!-- with empty $rows all three print "empty"; with data the else body is not emitted -->
  ```
- **Breaking out early is not an empty state**: once the body has run (even when the first iteration hits `<!--{break}-->`) the else body is skipped — use the `<!--{break}-->` / `<!--{continue}-->` directives or `break;` in a php block to leave early
- **Bare-form warning on non-iterable sources (v1.19.0 P3 behavior change)**: loops without
  `foreach-else` / `for-else` compile to the bare form (empty-state bookkeeping skipped) — a null
  or scalar source now raises PHP's native `foreach() argument must be of type array|object`
  warning (loops with an else use the guarded form and silently take the else branch). Add
  `foreach-else` (empty-state semantics) or cast the expression with `(array)` when the source
  may be null / scalar

### 6. continue control
- Skips the current iteration and continues with the next
- Syntax: `<!--{continue}-->`
- Can only be used inside a loop (skipping an iteration does not change the empty-state judgment — a body that has run is not empty)

### 7. break control
- Breaks out of the current loop
- Syntax: `<!--{break}-->`
- Can only be used inside a loop (breaking out early is not an empty state and does not take the loop-else branch)

### 8. Expression support
- **All valid PHP expressions are supported**: as long as the expression returns a traversable array or an object implementing the Traversable interface (Iterator / IteratorAggregate / Generator), it can be used
- **Function calls**: `<!--{loop range(1, 10) AS $i}-->`
- **Object method calls**: `<!--{loop $obj->getItems() AS $item}-->`
- **Chained object method calls**: `<!--{loop $obj->$category->getItems() AS $item}-->`
- **Array access**: `<!--{loop $category['items'] AS $item}-->`
- **Object property access**: `<!--{loop $obj->items AS $item}-->`
- **Nested function calls**: `<!--{loop array_merge($arr1, $arr2, range(1, 10)) AS $item}-->`
- **Complex expression combinations**: any combination of PHP expressions is supported

**Important note**: the template engine uses the `extractLoopExpression()` method to extract the expression part and then passes it unchanged to PHP's `foreach` statement. Therefore, **any valid PHP expression can be used**, as long as it returns a traversable array or an object implementing the Traversable interface.

## III. Usage Examples

### Example 1: Basic loop
```html
<!--{loop $items AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### Example 2: Loop with key and value
```html
<!--{loop $users $key => $user}-->
    <p>ID: {$key}, Name: {$user['name']}</p>
<!--{/loop}-->
```

### Example 3: Accessing loop index information
```html
<!--{loop $items AS $item}-->
    <p>
        Index: {$_zpte_loop->index},
        Iteration: {$_zpte_loop->iteration},
        Total: {$_zpte_loop->length},
        <!--{if $_zpte_loop->first}-->[first]<!--{/if}-->
        <!--{if $_zpte_loop->last}-->[last]<!--{/if}-->
        {$item}
    </p>
<!--{/loop}-->
```

### Example 4: Alternating styles (even/odd)
```html
<!--{loop $items AS $item}-->
    <div class="<!--{if $_zpte_loop->even}-->even<!--{else}-->odd<!--{/if}-->">
        {$_zpte_loop->iteration}. {$item}
    </div>
<!--{/loop}-->
```

### Example 5: Remaining count
```html
<!--{loop $items AS $item}-->
    <p>
        {$item} ({$_zpte_loop->remaining} left)
    </p>
<!--{/loop}-->
```

### Example 6: loop-else branch
```html
<!--{loop $emptyArray AS $item}-->
    <p>{$item}</p>
<!--{loop-else}-->
    <p>The array is empty</p>
<!--{/loop}-->
```

### Example 7: continue control
```html
<!--{loop $items AS $item}-->
    <!--{if $item == 'skip'}-->
        <!--{continue}-->
    <!--{/if}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### Example 8: Nested loops
```html
<!--{loop $categories AS $category}-->
    <h3>{$category['name']} (outer index: {$_zpte_loop->index})</h3>
    <ul>
        <!--{loop $category['items'] AS $item}-->
            <li>
                Outer index: {$_zpte_loop->parent->index},
                Inner index: {$_zpte_loop->index},
                {$item['name']}
            </li>
        <!--{/loop}-->
    </ul>
<!--{/loop}-->
```

### Example 9: Function calls
```html
<!--{loop range(1, 10) AS $i}-->
    <p>{$i}</p>
<!--{/loop}-->
```

### Example 10: break control
```html
<!--{loop $items AS $item}-->
    <!--{if $item == 'stop'}-->
        <!--{break}-->
    <!--{/if}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### Example 11: Multi-level nesting (3 levels)
```html
<!--{loop $regions AS $region}-->
    <h2>{$region['name']} (level 1 index: {$_zpte_loop->index})</h2>
    <!--{loop $region['cities'] AS $city}-->
        <h3>{$city['name']} (level 2 index: {$_zpte_loop->index}, parent index: {$_zpte_loop->parent->index})</h3>
        <ul>
            <!--{loop $city['districts'] AS $district}-->
                <li>
                    Level 1: {$_zpte_loop->parent->parent->index},
                    Level 2: {$_zpte_loop->parent->index},
                    Level 3: {$_zpte_loop->index},
                    {$district['name']}
                </li>
            <!--{/loop}-->
        </ul>
    <!--{/loop}-->
<!--{/loop}-->
```

### Example 12: Using other directives inside a loop (if, switch)
```html
<!--{loop $items AS $item}-->
    <!--{if $_zpte_loop->first}-->
        <div class="first-item">First: {$item}</div>
    <!--{elseif $_zpte_loop->last}-->
        <div class="last-item">Last: {$item}</div>
    <!--{else}-->
        <div class="normal-item">{$item}</div>
    <!--{/if}-->
    
    <!--{switch $_zpte_loop->index}-->
        <!--{case 0}-->
            <span>Index is 0</span>
        <!--{case 1}-->
            <span>Index is 1</span>
        <!--{default}-->
            <span>Other index</span>
    <!--{/switch}-->
<!--{/loop}-->
```

### Example 13: Array access expressions
```html
<!--{loop $categories AS $category}-->
    <h3>{$category['name']}</h3>
    <!--{loop $category['items'] AS $item}-->
        <p>{$item}</p>
    <!--{/loop}-->
<!--{/loop}-->
```

### Example 14: Object property access and method calls
```html
<!--{loop $obj->items AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $obj->getItems() AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### Example 15: Complex expressions
```html
<!--{loop array_merge($arr1, $arr2) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop array_filter($items, function($item) { return $item['active']; }) AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```

### Example 16: Chained object method calls
```html
<!--{loop $obj->$category->getItems() AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $data->getCategories()->getItems() AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```

### Example 17: Nested function calls
```html
<!--{loop array_merge($arr1, $arr2, range(1, 10)) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop array_slice(array_filter($items, function($i) { return $i > 0; }), 0, 10) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### Example 18: Mixed complex expressions
```html
<!--{loop array_merge($obj->getItems(), $category['items'], range(1, 5)) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $obj->getData()->filter(function($item) { return $item['active']; })->toArray() AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```

### Examples 19-25: Complex expression boundary test cases

The following test cases verify the template engine's ability to handle complex expressions, including various boundary cases:

#### Example 19: Deeply nested function calls
```html
<!--{loop array_slice(array_filter(array_map(function($x) { return $x * 2; }, range(1, 100)), function($x) { return $x > 10; }), 0, 10) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```
**Explanation**: tests multi-level nested function calls and anonymous functions.

#### Example 20: Chained object methods (multiple levels)
```html
<!--{loop $obj->getData()->filter(function($item) { return $item['active']; })->map(function($item) { return $item['name']; })->toArray() AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```
**Explanation**: tests multi-level chained object method calls, including anonymous functions.

#### Example 21: Mixing array access with object methods
```html
<!--{loop $data['categories'][0]['items'] AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $obj->getCategories()['items'] AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $data[$key]['items'] AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```
**Explanation**: tests mixing array access with object methods and dynamic key names.

#### Example 22: Parentheses inside string arguments
```html
<!--{loop array_filter($items, function($item) { return strpos($item['name'], '(') !== false; }) AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```
**Explanation**: tests parentheses inside string arguments, ensuring the bracket-matching algorithm does not misjudge.

#### Example 23: Escape character handling
```html
<!--{loop array_map(function($x) { return str_replace('\\', '/', $x); }, $paths) AS $path}-->
    <p>{$path}</p>
<!--{/loop}-->
```
**Explanation**: tests escape character handling, ensuring escape characters do not affect expression extraction.

#### Example 24: Complex conditional expressions
```html
<!--{loop array_filter($items, function($item) { return $item['status'] == 'active' && $item['count'] > 0 && !empty($item['tags']); }) AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```
**Explanation**: tests expressions containing complex conditions.

#### Example 25: Mixing all complex features
```html
<!--{loop array_merge(
    $obj->getCategories()->filter(function($cat) { return $cat['active']; })->toArray(),
    array_map(function($item) { return $item['name']; }, $data['items']),
    range(1, 10)
) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```
**Explanation**: tests mixing all complex features (chained calls, anonymous functions, array access, function calls, multi-line format).

## IV. Technical Implementation Details

### 1. Stack structure
- `$__zpte_loop_stack` - loop object stack (used to manage nested loops)

### 2. Code generation structure
```php
// The data source is evaluated once and materialized: arrays as-is; Traversables become a key/value pair list
// (order preserved, duplicate keys kept); scalars / null become an empty array
$src = (<expression>);
if (sizeof($pairs) > 0) {
    // Initialize the stack (when the stack is empty, snapshot the $_zpte_loop value held on entering this compile unit)
    // Create the loop object and push it onto the stack
    foreach ($pairs as $k => $v) {
        // Restore the real key / value (arrays take them directly; Traversables take the pair-list element)
        // Update loop information
        // Set the global $_zpte_loop variable
        // Loop body content
    }
    // Pop the stack and restore the parent loop
} else {
    // loop-else branch body (empty when no loop-else is written)
}
```

> Real product variable names carry a compile-sequence prefix (`$__zteL_src_<seq>__` and so on), one
> set per loop instance — nested loops never overwrite each other; the sketch above shows the structure only.

### 3. Loop object structure
```php
$_zpte_loop = (object) array(
    'index' => 0,           // current index (starting from 0)
    'iteration' => 1,       // current iteration number (starting from 1)
    'length' => count($arr), // total array length
    'first' => true,        // whether this is the first element
    'last' => false,        // whether this is the last element
    'even' => true,         // whether this is an even index
    'odd' => false,         // whether this is an odd index
    'remaining' => 9,        // number of remaining iterations
    'parent' => $parentLoop, // parent loop object (for nested loops)
);
```

## V. Variable Scope

### 1. Loop variable scope
- Loop variables (such as `$item`, `$key`, `$value`) are valid inside the loop body
- After the loop ends, the loop variables still retain the values of the last iteration
- In nested loops, inner loops can access the variables of outer loops

### 2. $_zpte_loop object scope
- `$_zpte_loop` is valid inside the loop body
- After the loop ends, `$_zpte_loop` is cleared or restored to the parent loop object
- In nested loops, `$_zpte_loop` always points to the current loop object

### 3. Example
```html
<!--{loop $items AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
<!-- After the loop ends, $item is still accessible and holds the value of the last iteration -->
<p>Last item: {$item}</p>
```

## VI. Known Issues and Limitations

### 1. Limitations
- The loop data source must be an array or an object implementing the Traversable interface; values that are neither (scalars / null) are treated as an empty collection — the loop body is skipped and the loop-else branch runs
- `continue` and `break` can only be used inside a loop
- Expressions must return a traversable array or an object implementing the Traversable interface
- Expressions must be valid PHP syntax; the template engine passes them unchanged to PHP's `foreach` statement

### 2. Caveats
- Loop variables persist after the loop ends, so beware of variable pollution
- In nested loops, the inner loop overwrites the outer loop's `$_zpte_loop`; use `parent` to access the outer loop
- `break` only breaks out of the current loop, not the outer loop
- Complex expressions are re-evaluated on every iteration; if the computation is expensive, precompute it in PHP code

### 3. Expression Boundary Handling
The template engine's `extractLoopExpression()` method uses a bracket-matching algorithm and correctly handles the following boundary cases:
- ✅ **Nested parentheses**: supports arbitrarily deep nesting of parentheses (round brackets and square brackets)
- ✅ **String literals**: correctly handles parentheses, quotes and other special characters inside strings
- ✅ **Escape characters**: correctly handles escape characters without affecting expression extraction
- ✅ **Multi-line expressions**: supports expressions in multi-line format (such as Example 25)
- ✅ **Dynamic properties**: supports dynamic property access such as `$obj->$variable`
- ✅ **Mixed syntax**: supports any combination of array access, object methods and function calls

**Known limitations**:
- Expressions must be valid PHP syntax
- Expressions must return a traversable array or an object implementing the Traversable interface
- A syntactically broken expression (unclosed bracket, stray token, …) is rejected at compile time with "'loop' directive arguments cannot be parsed" (none of the six forms match; the template line is reported) — it never reaches runtime
