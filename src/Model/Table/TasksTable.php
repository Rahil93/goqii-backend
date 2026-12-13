<?php
declare(strict_types=1);

namespace App\Model\Table;

use ArrayObject;
use Cake\Event\EventInterface;
use Cake\I18n\Date;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class TasksTable extends Table
{
    /**
     * Allowed `status` values; keep in sync with the CreateTasks migration enum.
     *
     * @var list<string>
     */
    public const STATUSES = ['todo', 'in-progress', 'done'];

    /**
     * Allowed `priority` values; keep in sync with the CreateTasks migration enum.
     *
     * @var list<string>
     */
    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('tasks');
        $this->setPrimaryKey('id');
        $this->setDisplayField('title');

        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created' => 'new',
                    'updated' => 'always',
                ],
            ],
        ]);

        // Accept due_date as DD-MM-YYYY (see App\Database\Type\DmyDateType).
        $this->getSchema()->setColumnType('due_date', 'date_dmy');

        $this->belongsTo('Users', [
            'foreignKey' => 'owner_id',
            'propertyName' => 'owner',
        ]);
    }

    /**
     * Trim title and description before validation, on create and update.
     * A description that is empty after trimming is stored as null.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event The beforeMarshal event.
     * @param \ArrayObject<string, mixed> $data Request data.
     * @param \ArrayObject<string, mixed> $options Marshaller options.
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        foreach (['title', 'description'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }
        if (isset($data['description']) && $data['description'] === '') {
            $data['description'] = null;
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('title')
            ->maxLength('title', 255)
            ->requirePresence('title', 'create')
            ->notEmptyString('title');

        $validator
            ->scalar('description')
            ->allowEmptyString('description');

        $validator
            ->notEmptyString('status')
            ->inList('status', self::STATUSES, 'Status must be one of: ' . implode(', ', self::STATUSES));

        $validator
            ->notEmptyString('priority')
            ->inList('priority', self::PRIORITIES, 'Priority must be one of: ' . implode(', ', self::PRIORITIES));

        $validator
            ->allowEmptyDate('due_date')
            ->add('due_date', 'dmy', [
                'rule' => function (mixed $value): bool {
                    return is_string($value)
                        && preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $value, $m) === 1
                        && checkdate((int)$m[2], (int)$m[1], (int)$m[3]);
                },
                'message' => 'Due date must be a valid date in DD-MM-YYYY format.',
                'last' => true,
            ])
            ->add('due_date', 'notPast', [
                'rule' => function (mixed $value): bool {
                    $date = Date::createFromFormat('!d-m-Y', (string)$value);

                    return $date >= Date::today();
                },
                'on' => 'create',
                'message' => 'Due date cannot be in the past.',
            ]);

        $validator
            ->integer('owner_id')
            ->allowEmptyString('owner_id');

        return $validator;
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('owner_id', 'Users', 'Owner does not exist.'), ['errorField' => 'owner_id']);

        return $rules;
    }
}
