<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20240101000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create currency_rates table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE currency_rates (
            id SERIAL PRIMARY KEY,
            date DATE NOT NULL,
            currency_code VARCHAR(10) NOT NULL,
            nominal INTEGER NOT NULL,
            value NUMERIC(15, 6) NOT NULL
        )');

        $this->addSql('CREATE UNIQUE INDEX unique_date_currency ON currency_rates (date, currency_code)');

        $this->addSql('CREATE TABLE messenger_messages (
            id BIGSERIAL PRIMARY KEY,
            body TEXT NOT NULL,
            headers TEXT NOT NULL,
            queue_name VARCHAR(190) NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL
        )');

        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0 ON messenger_messages (queue_name)');
        $this->addSql('CREATE INDEX IDX_75EA56E0E3BD61CE ON messenger_messages (available_at)');
        $this->addSql('CREATE INDEX IDX_75EA56E016BA31DB ON messenger_messages (delivered_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS currency_rates');
        $this->addSql('DROP TABLE IF EXISTS messenger_messages');
    }
}
