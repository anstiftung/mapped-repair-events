<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Traits;

use App\Model\Table\EventsTable;
use App\Model\Table\PostsTable;
use App\Model\Table\UsersTable;
use App\Model\Table\WorkshopsTable;
use App\Test\TestCase\AppTestCase;
use RuntimeException;

class ImageUploadTraitTest extends AppTestCase
{

    /** @var list<string> */
    private array $files = [];

    public function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function createImageFiles(EventsTable|WorkshopsTable|UsersTable|PostsTable $table, string $image): array
    {
        $files = $table->getImageFiles($image);
        foreach ($files as $file) {
            if (file_exists($file)) {
                $this->markTestSkipped('Existing image file must not be overwritten: ' . $file);
            }
        }
        foreach ($files as $file) {
            file_put_contents($file, 'image');
            $this->files[] = $file;
        }
        return $files;
    }

    public function testRemovedImageIsDeletedAfterSave(): void
    {
        foreach (['Workshops', 'Posts', 'Users'] as $tableName) {
            /** @var WorkshopsTable|PostsTable|UsersTable $table */
            $table = $this->getTableLocator()->get($tableName);
            $entity = $table->find()->firstOrFail();
            $uid = (int) $entity->get('uid');
            $files = $this->createImageFiles($table, $uid . '.jpg');
            $table->updateAll(['image' => $uid . '.jpg?123'], ['uid' => $uid]);

            $entity = $table->get($uid);
            $entity->set('image', '');
            $table->saveOrFail($entity, ['validate' => false]);

            $this->assertEmpty($table->get($uid)->get('image'), $tableName);
            foreach ($files as $file) {
                $this->assertFileDoesNotExist($file, $tableName);
            }
        }
    }

    public function testRemovedImageIsNotDeletedOnRollback(): void
    {
        /** @var WorkshopsTable $table */
        $table = $this->getTableLocator()->get('Workshops');
        $entity = $table->find()->firstOrFail();
        $uid = (int) $entity->get('uid');
        $files = $this->createImageFiles($table, $uid . '.jpg');
        $table->updateAll(['image' => $uid . '.jpg?123'], ['uid' => $uid]);

        try {
            $table->getConnection()->transactional(function () use ($table, $uid): void {
                $entity = $table->get($uid);
                $entity->set('image', '');
                $table->saveOrFail($entity, ['validate' => false]);
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame($uid . '.jpg?123', $table->get($uid)->get('image'));
        foreach ($files as $file) {
            $this->assertFileExists($file);
        }
    }

    public function testImageOfOtherObjectIsNotDeleted(): void
    {
        /** @var WorkshopsTable $table */
        $table = $this->getTableLocator()->get('Workshops');
        $entities = $table->find()->limit(2)->all()->toList();
        $otherUid = (int) $entities[1]->get('uid');
        $files = $this->createImageFiles($table, $otherUid . '.jpg');
        $uid = (int) $entities[0]->get('uid');
        $table->updateAll(['image' => $otherUid . '.jpg?123'], ['uid' => $uid]);

        $entity = $table->get($uid);
        $entity->set('image', '');
        $table->saveOrFail($entity, ['validate' => false]);

        foreach ($files as $file) {
            $this->assertFileExists($file);
        }
    }


    public function testIsValidImage(): void
    {
        /** @var EventsTable $eventsTable */
        $eventsTable = $this->getTableLocator()->get('Events');
        foreach (['123.jpg', '123.jpg?1700000000', '5.JPEG', '7.png', '8.gif', '9.jfif?123'] as $image) {
            $this->assertTrue($eventsTable->isValidImage($image), $image);
        }
        foreach (['', 'abc.jpg', '123.php', '123.jpg.php', '../123.jpg', '123.jpg/../456.jpg', 'sub/123.jpg', '123.jpg ', ' 123.jpg', '123.jpg?', '123.jpg?1" onerror="alert()', '123.jpg" onerror="alert()', "123.jpg?1\n"] as $image) {
            $this->assertFalse($eventsTable->isValidImage($image), $image);
            $this->assertSame([], $eventsTable->getImageFiles($image), $image);
        }
    }

    public function testCopyForeignImageWithInvalidImageClearsImage(): void
    {
        /** @var EventsTable $eventsTable */
        $eventsTable = $this->getTableLocator()->get('Events');
        $event = $eventsTable->find()->firstOrFail();
        $uid = (int) $event->get('uid');
        $eventsTable->updateAll(['image' => '../123.jpg'], ['uid' => $uid]);

        $event = $eventsTable->get($uid);
        $eventsTable->copyForeignImage($event);

        $this->assertSame('', $event->get('image'));
        $this->assertSame('', (string) $eventsTable->get($uid)->get('image'));
    }

    public function testCopyForeignImageWithInvalidOwnImageClearsImage(): void
    {
        /** @var EventsTable $eventsTable */
        $eventsTable = $this->getTableLocator()->get('Events');
        $uid = (int) $eventsTable->find()->firstOrFail()->get('uid');
        $eventsTable->updateAll(['image' => $uid . '.jpg" onerror="alert()'], ['uid' => $uid]);

        $eventsTable->copyForeignImage($eventsTable->get($uid));

        $this->assertSame('', (string) $eventsTable->get($uid)->get('image'));
    }

    public function testImageIsValidatedInEveryValidator(): void
    {
        $validators = [
            'Users' => ['default', 'UserEditUser', 'UserEditAdmin', 'Registration'],
            'Workshops' => ['default', 'admin'],
            'Events' => ['default'],
            'Posts' => ['default', 'admin'],
        ];
        foreach ($validators as $tableName => $names) {
            $table = $this->getTableLocator()->get($tableName);
            foreach ($names as $name) {
                foreach (['3.jpg" onerror="alert()" x="', ['3.jpg']] as $image) {
                    $errors = $table->getValidator($name)->validate(['image' => $image], false);
                    $this->assertArrayHasKey('image', $errors, $tableName . ' ' . $name);
                }
                foreach (['', '3.jpg?1700000000'] as $image) {
                    $errors = $table->getValidator($name)->validate(['image' => $image], false);
                    $this->assertArrayNotHasKey('image', $errors, $tableName . ' ' . $name);
                }
            }
        }
    }

}
