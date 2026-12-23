# Copy data

The copy process copies data from the import tables to the application tables.

```yaml
<name>:
    copy:
        target: _user
        strategy: insert_or_update
        strategy_options:
            # ...
        mapping:
            # ...
```

| Name               | Mandatory (default)    | Type                                       |                                                                                                     |
|--------------------|------------------------| ------------------------------------------ |-----------------------------------------------------------------------------------------------------|
| `target`           | ✅                      | string                                     | Name of the application's target table                                                              |
| `strategy`         | ➖ (`insert_or_update`) | Voir [strategy](#strategy)                 | Copy strategy                                                                                       |
| `strategy_options` | ➖                      | Voir [strategy_options](#strategy_options) |                                                                                                     |
| `mapping`          | ✅                      | Voir [mapping](#mapping)                   | Table showing the relationship between the columns in the import table and those in the application |

## strategy

Four strategies are available:

| Name              | Supported DBMS         | Behaviour                                                                                                                                          |
| ---------------- | ---------------------- |----------------------------------------------------------------------------------------------------------------------------------------------------|
| insert           | MySQL, PostgreSQL 9.4+ | The simplest strategy is to execute `INSERT INTO ... SELECT ...`. Does not handle `NOT NULL` or `UNIQUE` constraints.                              |
| insert_ignore    | MySQL, PostgreSQL 9.5+ | Ignores conflicting lines                                                                                                                          |
| insert_or_update | MySQL, PostgreSQL 9.5+ | Executes an `UPDATE` in the event of a conflict. Uses `INSERT ... ON DUPLICATE KEY` in MySQL and `INSERT ... ON CONLICT DO UPDATE` in PostgreSQL   |
| update           | MySQL, PostgreSQL      | Only updates the rows that already exist in the target table, nothing is inserted. See [update strategy](#update-strategy)                         |

### update strategy

The `update` strategy executes a single `UPDATE` joining the target table (alias `t`) with the import table (alias `temp`).
Rows of the import table that have no match in the target table are ignored.

```yaml
<name>:
    copy:
        target: article
        strategy: update
        strategy_options:
            conflict_target: id
        mapping:
            reference: id
            name: name
            description: description
```

```sql
-- PostgreSQL
UPDATE article t SET name = temp.name, description = temp.description
FROM import.article temp
WHERE t.id = temp.reference

-- MySQL
UPDATE article t INNER JOIN import.article temp ON t.id = temp.reference
SET t.name = temp.name, t.description = temp.description
```

- `conflict_target` is mandatory, on MySQL too: it lists the column(s) of the target table that identify a row (`id`, or `code, locale` for a composite key). Expressions are not supported.
- Each column of `conflict_target` must be in the mapping, this is how the matching column of the import table is found (`reference` in the example). These columns are never updated.
- `non_updateable_fields`, `joins` and `copy_condition` are supported. `distinct` is ignored.
- The value of a column is `update_sql` if defined, else `sql`, else the column of the import table.
- The target and import tables often share column names: prefix the columns with `temp.` (or `t.`) in `sql`, `update_sql` and `copy_condition` to avoid ambiguous references.
- If several rows of the import table match the same target row, only one of them is applied and which one is not predictable. Make sure the key is unique in the imported file.

## strategy_options

```yaml
<name>:
    copy:
        strategy_options:
            copy_condition: email_commercial IS NOT NULL
            distinct: true
            joins: INNER JOIN table ON (table.email = temp.email_commercial)
            conflict_target: email
            # OR
            conflict_target:
                sql: "(email)"
            non_updateable_fields: ["email", "username"]
```

| Name                    | Mandatory (default) | Type                    |                                                                                                                                                                                                                                                                                                                                                                                                          |
|-------------------------|---------------------|-------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `copy_condition`        | ➖                   | string                  | SQL condition to insert in the insertion query (omit `WHERE`)                                                                                                                                                                                                                                                                                                                                            |
| `distinct`              | ➖ (`false`)         | boolean                 | Inserts `DISTINCT` in the selection query                                                                                                                                                                                                                                                                                                                                                                |
| `joins`                 | ➖                   | string                  | SQL joins to be inserted in the selection query                                                                                                                                                                                                                                                                                                                                                          |
| `conflict_target`       | ➖                   | string; ['sql': string] | (PostgreSQL AND `strategy=insert_or_update&#124;insert_ignore` only, mandatory if `strategy=insert_or_update`; see [update strategy](#update-strategy) for `strategy=update`). Column index(es) to be used in `ON CONFLICT`, see [PostgreSQL documentation](https://www.postgresql.org/docs/current/sql-insert.html#SQL-ON-CONFLICT). When passed as a string, parentheses are added around the value. When passed in the 'sql' array key, the value is inserted as-is. |
| `non_updateable_fields` | ➖ (`[]`)            | string[]                | List of fields not to be updated during imports                                                                                                                                                                                                                                                                                                                                                          |

## mapping

```yaml
<name>:
    copy:
        mapping:
            <name_1>:
                property: [email, username]
            <name_2>: lastname
            <name_3>: firstname
            created_at:
                property: [created_at, updated_at]
            created_by:
                property: [created_by, updated_by]
            status:
                property: status
                sql: "'enabled'"
            type:
                property: type
                sql: "'commercial'"
            salt:
                property: salt
                sql: "'salt_bidon'"
            password_token:
                property: password_token
                sql: "'token_bidon'"
```

| Name         | Mandatory (default)   | Type                   |                                                                         |
|--------------|-----------------------| ---------------------- |-------------------------------------------------------------------------|
| `<name>`     | ✅                     |                        | Replace `<name>` with the name of the column to be created              |
| `property`   | ➖                     | string[] &#124; string | List of columns in the application in which to insert the data          |
| `sql`        | ➖ (`null`)            | boolean                | SQL statement of the value to be inserted in the target column          |
| `update_sql` | ➖ (`null`)            | string                 | SQL statement `UPDATE                                                   |

## ⚠️ Prevent database sequence incrementation

By default, when performing an import, each row will trigger an auto-increment on the `target` table. 

This can cause issues with recurring imports: running the same import multiple times will cause the ID sequence to increment for each row, even though no new insertion is actually made.

To prevent this, you should add a join statement on the existing table to retrieve the existing id.

```yaml
strategy_options:
    joins: LEFT JOIN my_table current ON current.code = temp.code
```

```yaml
mapping:
    id:
        property: id
        sql: COALESCE(current.id, nextval('my_table_id_seq'))
```
