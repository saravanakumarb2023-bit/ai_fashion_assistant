-- =========================================
-- DATABASE: fashion_assistant
-- =========================================
CREATE DATABASE IF NOT EXISTS fashion_assistant;
USE fashion_assistant;

-- =========================================
-- TABLE: users
-- =========================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP 
        ON UPDATE CURRENT_TIMESTAMP
);

-- =========================================
-- TABLE: wardrobe_items
-- =========================================
CREATE TABLE wardrobe_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(255),
    category ENUM('top','bottom','shoes','outerwear','accessory'),
    color VARCHAR(50),
    season ENUM('all','spring','summer','fall','winter'),
    occasion ENUM('casual','formal','business','sport','party'),
    item_condition ENUM('new','good','fair','poor'),
    cost DECIMAL(10,2),
    image_data LONGTEXT,
    image_path VARCHAR(500),
    is_favorite TINYINT(1) DEFAULT 0,
    times_worn INT DEFAULT 0,
    last_worn DATE,
    brand VARCHAR(255),
    size VARCHAR(50),
    material VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP 
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_wardrobe_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
);

-- =========================================
-- TABLE: outfits
-- =========================================
CREATE TABLE outfits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(255),
    description TEXT,
    occasion VARCHAR(100),
    season VARCHAR(50),
    items LONGTEXT,
    weather VARCHAR(50),

    top_item_id INT,
    bottom_item_id INT,
    shoes_item_id INT,
    outerwear_item_id INT,

    is_favorite TINYINT(1) DEFAULT 0,
    times_worn INT DEFAULT 0,
    last_worn DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_outfit_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_outfit_top
        FOREIGN KEY (top_item_id) REFERENCES wardrobe_items(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_outfit_bottom
        FOREIGN KEY (bottom_item_id) REFERENCES wardrobe_items(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_outfit_shoes
        FOREIGN KEY (shoes_item_id) REFERENCES wardrobe_items(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_outfit_outerwear
        FOREIGN KEY (outerwear_item_id) REFERENCES wardrobe_items(id)
        ON DELETE SET NULL
);

-- =========================================
-- TABLE: outfit_items (Many-to-Many)
-- =========================================
CREATE TABLE outfit_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    outfit_id INT NOT NULL,
    item_id INT NOT NULL,
    item_type ENUM('top','bottom','dress','shoes','outerwear','accessory'),
    position INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_outfit_items_outfit
        FOREIGN KEY (outfit_id) REFERENCES outfits(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_outfit_items_item
        FOREIGN KEY (item_id) REFERENCES wardrobe_items(id)
        ON DELETE CASCADE
);
