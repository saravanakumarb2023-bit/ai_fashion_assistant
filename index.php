<?php
session_start();
include 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: /fashions/signin.php");
    exit;
}

// Gemini API Configuration
define('GEMINI_API_KEY', 'AIzaSyBYZyiluTe_xlWuTJWGmHJdSQxIoqm495A');
define('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent');

// Wardrobe Controller Class with Gemini integration
class WardrobeController {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }

    // Check if table column exists
    private function columnExists($table, $column) {
        $result = $this->conn->query("SHOW COLUMNS FROM $table LIKE '$column'");
        return $result->num_rows > 0;
    }

    // Add new wardrobe item
    public function addItem($user_id, $data) {
        $imageData = '';
        
        // Handle image upload
        if (isset($_FILES['item_image']) && $_FILES['item_image']['error'] === UPLOAD_ERR_OK) {
            $imageTmpPath = $_FILES['item_image']['tmp_name'];
            $imageType = $_FILES['item_image']['type'];
            $imageData = base64_encode(file_get_contents($imageTmpPath));
            $imageData = "data:{$imageType};base64,{$imageData}";
        } else {
            $imageData = $this->generateDefaultImage($data['category'], $data['color']);
        }
        
        try {
            // Check which columns exist
            $hasImageData = $this->columnExists('wardrobe_items', 'image_data');
            $hasBrand = $this->columnExists('wardrobe_items', 'brand');
            $hasSize = $this->columnExists('wardrobe_items', 'size');
            $hasMaterial = $this->columnExists('wardrobe_items', 'material');
            
            // Prepare variables for binding
            $brand = isset($data['brand']) ? $data['brand'] : '';
            $size = isset($data['size']) ? $data['size'] : '';
            $material = isset($data['material']) ? $data['material'] : '';
            
            if ($hasImageData && $hasBrand && $hasSize && $hasMaterial) {
                // All columns exist
                $stmt = $this->conn->prepare("INSERT INTO wardrobe_items (user_id, name, category, color, season, occasion, item_condition, cost, image_data, brand, size, material) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("issssssdssss", 
                    $user_id,
                    $data['item_name'],
                    $data['category'],
                    $data['color'],
                    $data['season'],
                    $data['occasion'],
                    $data['condition'],
                    $data['cost'],
                    $imageData,
                    $brand,
                    $size,
                    $material
                );
            } else if ($hasImageData) {
                // Only image_data column exists
                $stmt = $this->conn->prepare("INSERT INTO wardrobe_items (user_id, name, category, color, season, occasion, item_condition, cost, image_data) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("issssssds", 
                    $user_id,
                    $data['item_name'],
                    $data['category'],
                    $data['color'],
                    $data['season'],
                    $data['occasion'],
                    $data['condition'],
                    $data['cost'],
                    $imageData
                );
            } else {
                // Basic columns only
                $stmt = $this->conn->prepare("INSERT INTO wardrobe_items (user_id, name, category, color, season, occasion, item_condition, cost) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("issssssd", 
                    $user_id,
                    $data['item_name'],
                    $data['category'],
                    $data['color'],
                    $data['season'],
                    $data['occasion'],
                    $data['condition'],
                    $data['cost']
                );
            }
            
            if ($stmt->execute()) {
                return ['success' => true, 'message' => 'Item added successfully!', 'item_id' => $stmt->insert_id];
            } else {
                return ['success' => false, 'message' => 'Failed to add item: ' . $stmt->error];
            }
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }

    // Get all wardrobe items for user
    public function getItems($user_id, $filters = []) {
        try {
            $query = "SELECT * FROM wardrobe_items WHERE user_id = ?";
            $params = [$user_id];
            $types = "i";
            
            // Add filters
            if (!empty($filters['category'])) {
                $query .= " AND category = ?";
                $params[] = $filters['category'];
                $types .= "s";
            }
            
            if (!empty($filters['season'])) {
                $query .= " AND (season = ? OR season = 'all')";
                $params[] = $filters['season'];
                $types .= "s";
            }
            
            if (!empty($filters['occasion'])) {
                $query .= " AND occasion = ?";
                $params[] = $filters['occasion'];
                $types .= "s";
            }
            
            $query .= " ORDER BY created_at DESC";
            
            $stmt = $this->conn->prepare($query);
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            
            $items = [];
            while ($row = $result->fetch_assoc()) {
                // Ensure image_data exists, generate default if not
                if (empty($row['image_data'])) {
                    $row['image_data'] = $this->generateDefaultImage($row['category'], $row['color']);
                }
                $items[] = $row;
            }
            
            return ['success' => true, 'data' => $items];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Failed to get items: ' . $e->getMessage()];
        }
    }

    // Get wardrobe statistics
    public function getStats($user_id) {
        try {
            $query = "SELECT 
                        COUNT(*) as total_items,
                        COALESCE(SUM(cost), 0) as total_value,
                        COUNT(CASE WHEN category = 'top' THEN 1 END) as tops,
                        COUNT(CASE WHEN category = 'bottom' THEN 1 END) as bottoms,
                        COUNT(CASE WHEN category = 'dress' THEN 1 END) as dresses,
                        COUNT(CASE WHEN category = 'shoes' THEN 1 END) as shoes,
                        COUNT(CASE WHEN category = 'outerwear' THEN 1 END) as outerwear,
                        COUNT(CASE WHEN category = 'accessory' THEN 1 END) as accessories
                     FROM wardrobe_items 
                     WHERE user_id = ?";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $stats = $result->fetch_assoc();
            
            return ['success' => true, 'data' => $stats];
        } catch (Exception $e) {
            // Return default stats if query fails
            return ['success' => true, 'data' => [
                'total_items' => 0,
                'total_value' => 0,
                'tops' => 0,
                'bottoms' => 0,
                'dresses' => 0,
                'shoes' => 0,
                'outerwear' => 0,
                'accessories' => 0
            ]];
        }
    }

    // Delete wardrobe item
    public function deleteItem($item_id, $user_id) {
        try {
            $stmt = $this->conn->prepare("DELETE FROM wardrobe_items WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $item_id, $user_id);
            
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    return ['success' => true, 'message' => 'Item deleted successfully!'];
                } else {
                    return ['success' => false, 'message' => 'Item not found'];
                }
            } else {
                return ['success' => false, 'message' => 'Failed to delete item: ' . $stmt->error];
            }
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }

    // Add outfit to wardrobe (UPDATED for your current schema)
    public function addOutfit($user_id, $data) {
        try {
            // Check if outfits table exists
            $checkTable = $this->conn->query("SHOW TABLES LIKE 'outfits'");
            if ($checkTable->num_rows === 0) {
                return ['success' => false, 'message' => 'Outfits table does not exist'];
            }
            
            // Extract items from the outfit data
            $items = $data['items'];
            
            // Find specific item types for your schema
            $top_item_id = null;
            $bottom_item_id = null;
            $shoes_item_id = null;
            $outerwear_item_id = null;
            
            foreach ($items as $itemId) {
                // Get the item details to determine its category
                $itemStmt = $this->conn->prepare("SELECT id, category FROM wardrobe_items WHERE id = ?");
                $itemStmt->bind_param("i", $itemId);
                $itemStmt->execute();
                $itemResult = $itemStmt->get_result();
                
                if ($itemRow = $itemResult->fetch_assoc()) {
                    switch ($itemRow['category']) {
                        case 'top':
                        case 'dress':
                            $top_item_id = $itemRow['id'];
                            break;
                        case 'bottom':
                            $bottom_item_id = $itemRow['id'];
                            break;
                        case 'shoes':
                            $shoes_item_id = $itemRow['id'];
                            break;
                        case 'outerwear':
                            $outerwear_item_id = $itemRow['id'];
                            break;
                    }
                }
                $itemStmt->close();
            }
            
            // Use weather as a placeholder for season since your table has weather column
            $weather = $data['season']; // Using season data for weather column
            
            $stmt = $this->conn->prepare("INSERT INTO outfits (user_id, name, occasion, weather, top_item_id, bottom_item_id, shoes_item_id, outerwear_item_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssiiii", 
                $user_id,
                $data['outfit_name'],
                $data['occasion'],
                $weather,
                $top_item_id,
                $bottom_item_id,
                $shoes_item_id,
                $outerwear_item_id
            );
            
            if ($stmt->execute()) {
                return ['success' => true, 'message' => 'Outfit saved successfully!', 'outfit_id' => $stmt->insert_id];
            } else {
                return ['success' => false, 'message' => 'Failed to save outfit: ' . $stmt->error];
            }
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }

    // Get all outfits for user (UPDATED for your current schema)
    public function getOutfits($user_id) {
        try {
            // First check if outfits table exists
            $checkTable = $this->conn->query("SHOW TABLES LIKE 'outfits'");
            if ($checkTable->num_rows === 0) {
                return ['success' => true, 'data' => []];
            }
            
            $stmt = $this->conn->prepare("SELECT * FROM outfits WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $outfits = [];
            while ($row = $result->fetch_assoc()) {
                // Build items array from individual item IDs
                $items = [];
                if (!empty($row['top_item_id'])) $items[] = $row['top_item_id'];
                if (!empty($row['bottom_item_id'])) $items[] = $row['bottom_item_id'];
                if (!empty($row['shoes_item_id'])) $items[] = $row['shoes_item_id'];
                if (!empty($row['outerwear_item_id'])) $items[] = $row['outerwear_item_id'];
                
                $row['items'] = $items;
                $row['season'] = $row['weather']; // Map weather to season for the frontend
                
                $outfits[] = $row;
            }
            
            return ['success' => true, 'data' => $outfits];
        } catch (Exception $e) {
            return ['success' => true, 'data' => []];
        }
    }

    // Delete outfit
    public function deleteOutfit($outfit_id, $user_id) {
        try {
            $stmt = $this->conn->prepare("DELETE FROM outfits WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $outfit_id, $user_id);
            
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    return ['success' => true, 'message' => 'Outfit deleted successfully!'];
                } else {
                    return ['success' => false, 'message' => 'Outfit not found'];
                }
            } else {
                return ['success' => false, 'message' => 'Failed to delete outfit: ' . $stmt->error];
            }
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    }

    // Generate default image
    private function generateDefaultImage($category, $color) {
        $color = ltrim($color, '#');
        switch ($category) {
            case 'top':
                return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200' viewBox='0 0 200 200'%3E%3Crect width='200' height='200' fill='%23f1f5f9'/%3E%3Cpath d='M60,80 L140,80 L140,160 L60,160 Z' fill='%23{$color}' stroke='%231e293b' stroke-width='2'/%3E%3Cpath d='M80,60 L80,80 M120,60 L120,80' stroke='%231e293b' stroke-width='2'/%3E%3C/svg%3E";
            case 'bottom':
                return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200' viewBox='0 0 200 200'%3E%3Crect width='200' height='200' fill='%23f1f5f9'/%3E%3Cpath d='M80,60 L120,60 L120,160 L80,160 Z' fill='%23{$color}' stroke='%231e293b' stroke-width='2'/%3E%3Cpath d='M80,100 L60,100 M120,100 L140,100' stroke='%231e293b' stroke-width='2'/%3E%3C/svg%3E";
            case 'dress':
                return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200' viewBox='0 0 200 200'%3E%3Crect width='200' height='200' fill='%23f1f5f9'/%3E%3Cpath d='M80,60 L120,60 L140,160 L60,160 Z' fill='%23{$color}' stroke='%231e293b' stroke-width='2'/%3E%3C/svg%3E";
            case 'shoes':
                return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200' viewBox='0 0 200 200'%3E%3Crect width='200' height='200' fill='%23f1f5f9'/%3E%3Cellipse cx='100' cy='140' rx='60' ry='25' fill='%23{$color}' stroke='%231e293b' stroke-width='2'/%3E%3Cpath d='M70,100 L130,100 L120,140 L80,140 Z' fill='%23{$color}' stroke='%231e293b' stroke-width='2'/%3E%3C/svg%3E";
            case 'outerwear':
                return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200' viewBox='0 0 200 200'%3E%3Crect width='200' height='200' fill='%23f1f5f9'/%3E%3Cpath d='M60,70 L140,70 L140,160 L60,160 Z' fill='%23{$color}' stroke='%231e293b' stroke-width='2'/%3E%3Cpath d='M80,50 L80,70 M120,50 L120,70' stroke='%231e293b' stroke-width='2'/%3E%3C/svg%3E";
            default:
                return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200' viewBox='0 0 200 200'%3E%3Crect width='200' height='200' fill='%23f1f5f9'/%3E%3Cpath d='M80,80 L120,80 L120,120 L80,120 Z' fill='%23{$color}' stroke='%231e293b' stroke-width='2'/%3E%3C/svg%3E";
        }
    }

    // Generate complete outfit image
    public function generateOutfitImage($outfitItems, $occasion, $season, $style) {
        // Create a composite image showing the complete outfit
        $outfitImage = $this->createOutfitComposite($outfitItems);
        return $outfitImage;
    }

    // Create composite outfit image
    private function createOutfitComposite($items) {
        // This is a simplified version - in a real app, you'd use GD library or ImageMagick
        // For now, we'll create an SVG that represents the complete outfit
        
        $itemsCount = count($items);
        $svgWidth = 400;
        $svgHeight = 500;
        
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$svgWidth.'" height="'.$svgHeight.'" viewBox="0 0 '.$svgWidth.' '.$svgHeight.'">';
        $svg .= '<rect width="'.$svgWidth.'" height="'.$svgHeight.'" fill="#f8fafc"/>';
        
        // Add a simple mannequin figure
        $svg .= '<circle cx="200" cy="100" r="40" fill="#e2e8f0" stroke="#cbd5e1" stroke-width="2"/>'; // Head
        $svg .= '<rect x="160" y="140" width="80" height="120" fill="#e2e8f0" stroke="#cbd5e1" stroke-width="2"/>'; // Body
        
        // Position items on the mannequin based on category
        $position = 0;
        foreach ($items as $item) {
            $color = ltrim($item['color'], '#');
            switch ($item['category']) {
                case 'top':
                case 'dress':
                    $svg .= '<rect x="170" y="150" width="60" height="80" fill="#'.$color.'" stroke="#1e293b" stroke-width="1" opacity="0.8"/>';
                    break;
                case 'bottom':
                    $svg .= '<rect x="170" y="230" width="60" height="60" fill="#'.$color.'" stroke="#1e293b" stroke-width="1" opacity="0.8"/>';
                    break;
                case 'shoes':
                    $svg .= '<rect x="160" y="290" width="30" height="20" fill="#'.$color.'" stroke="#1e293b" stroke-width="1" opacity="0.8"/>';
                    $svg .= '<rect x="210" y="290" width="30" height="20" fill="#'.$color.'" stroke="#1e293b" stroke-width="1" opacity="0.8"/>';
                    break;
                case 'outerwear':
                    $svg .= '<rect x="150" y="140" width="100" height="100" fill="#'.$color.'" stroke="#1e293b" stroke-width="1" opacity="0.6"/>';
                    break;
                case 'accessory':
                    // Add accessory as a small circle
                    $svg .= '<circle cx="'.(180 + $position * 40).'" cy="120" r="15" fill="#'.$color.'" stroke="#1e293b" stroke-width="1" opacity="0.8"/>';
                    $position++;
                    break;
            }
        }
        
        $svg .= '</svg>';
        
        return "data:image/svg+xml;base64," . base64_encode($svg);
    }

    // Get AI outfit recommendations using Gemini API
    public function getAIOutfitRecommendations($user_id, $occasion, $season, $style) {
        try {
            // Get user's wardrobe items
            $wardrobeResult = $this->getItems($user_id);
            if (!$wardrobeResult['success'] || empty($wardrobeResult['data'])) {
                return ['success' => false, 'message' => 'No wardrobe items found'];
            }
            
            $wardrobeItems = $wardrobeResult['data'];
            
            // Prepare wardrobe data for AI
            $wardrobeData = [];
            foreach ($wardrobeItems as $item) {
                $wardrobeData[] = [
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'color' => $item['color'],
                    'season' => $item['season'],
                    'occasion' => $item['occasion']
                ];
            }
            
            // Create prompt for Gemini
            $prompt = $this->createOutfitPrompt($wardrobeData, $occasion, $season, $style);
            
            // Call Gemini API
            $response = $this->callGeminiAPI($prompt);
            
            if ($response['success']) {
                // Generate outfit images for each recommendation
                $recommendationsWithImages = [];
                foreach ($response['recommendations'] as $outfit) {
                    // Find the actual item objects for this outfit
                    $outfitItems = [];
                    foreach ($outfit['items'] as $itemName) {
                        foreach ($wardrobeItems as $wardrobeItem) {
                            if ($wardrobeItem['name'] === $itemName) {
                                $outfitItems[] = $wardrobeItem;
                                break;
                            }
                        }
                    }
                    
                    // Generate complete outfit image
                    $outfitImage = $this->generateOutfitImage($outfitItems, $occasion, $season, $style);
                    
                    $recommendationsWithImages[] = [
                        'name' => $outfit['name'],
                        'description' => $outfit['description'],
                        'items' => $outfit['items'],
                        'outfit_image' => $outfitImage,
                        'item_ids' => array_column($outfitItems, 'id')
                    ];
                }
                
                return ['success' => true, 'recommendations' => $recommendationsWithImages];
            } else {
                return ['success' => false, 'message' => $response['message']];
            }
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'AI recommendation error: ' . $e->getMessage()];
        }
    }

    // Create prompt for Gemini API
    private function createOutfitPrompt($wardrobeData, $occasion, $season, $style) {
        $wardrobeText = "User's Wardrobe Items:\n";
        foreach ($wardrobeData as $item) {
            $wardrobeText .= "- {$item['name']} ({$item['category']}, {$item['color']}, {$item['season']} season, {$item['occasion']} occasion)\n";
        }
        
        $prompt = "You are a fashion stylist. Based on the user's wardrobe items below, suggest 3 complete outfit combinations for a {$occasion} occasion during {$season} season with a {$style} style.

        {$wardrobeText}

        Please provide the response in the following JSON format only:
        {
            \"outfits\": [
                {
                    \"name\": \"Creative Outfit Name\",
                    \"description\": \"Brief description of the outfit and why it works\",
                    \"items\": [\"Exact Item Name 1\", \"Exact Item Name 2\", \"Exact Item Name 3\", ...]
                }
            ]
        }

        Important rules:
        1. Use ONLY the exact item names from the user's wardrobe listed above
        2. Each outfit should be a complete set (top, bottom, shoes, and optionally outerwear/accessories)
        3. Focus on creating cohesive, stylish outfits that match the occasion, season, and style preference
        4. Make sure the color combinations work well together
        5. Each outfit should use 3-5 items total";
        
        return $prompt;
    }

    // Call Gemini API
    private function callGeminiAPI($prompt) {
        $data = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'text' => $prompt
                        ]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.7,
                'topK' => 40,
                'topP' => 0.95,
                'maxOutputTokens' => 1024,
            ]
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, GEMINI_API_URL . '?key=' . GEMINI_API_KEY);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            return ['success' => false, 'message' => 'Gemini API error: HTTP ' . $httpCode];
        }

        $responseData = json_decode($response, true);
        
        if (!isset($responseData['candidates'][0]['content']['parts'][0]['text'])) {
            return ['success' => false, 'message' => 'Invalid response from Gemini API'];
        }

        $textResponse = $responseData['candidates'][0]['content']['parts'][0]['text'];
        
        // Extract JSON from response
        $jsonStart = strpos($textResponse, '{');
        $jsonEnd = strrpos($textResponse, '}');
        
        if ($jsonStart === false || $jsonEnd === false) {
            return ['success' => false, 'message' => 'Could not parse AI response'];
        }
        
        $jsonString = substr($textResponse, $jsonStart, $jsonEnd - $jsonStart + 1);
        $recommendations = json_decode($jsonString, true);
        
        if (json_last_error() !== JSON_ERROR_NONE || !isset($recommendations['outfits'])) {
            return ['success' => false, 'message' => 'Invalid JSON in AI response'];
        }

        return ['success' => true, 'recommendations' => $recommendations['outfits']];
    }

    // Get AI style advice and trends
    public function getAIStyleAdvice($user_id) {
        try {
            // Get user's wardrobe items for context
            $wardrobeResult = $this->getItems($user_id);
            $wardrobeItems = $wardrobeResult['success'] ? $wardrobeResult['data'] : [];
            
            $wardrobeSummary = "User has " . count($wardrobeItems) . " items in their wardrobe. ";
            if (!empty($wardrobeItems)) {
                $categories = array_count_values(array_column($wardrobeItems, 'category'));
                foreach ($categories as $category => $count) {
                    $wardrobeSummary .= "{$count} {$category}s, ";
                }
            }
            
            $prompt = "You are a fashion expert. Provide brief, helpful style advice and current fashion trends for someone with the following wardrobe: {$wardrobeSummary}

            Please provide the response in the following JSON format:
            {
                \"trends\": [
                    \"Trend 1 description\",
                    \"Trend 2 description\",
                    \"Trend 3 description\"
                ],
                \"advice\": [
                    \"Style advice 1\",
                    \"Style advice 2\",
                    \"Style advice 3\"
                ]
            }

            Keep the advice practical and personalized based on the wardrobe summary. Focus on current seasonal trends and timeless style tips.";

            $response = $this->callGeminiAPI($prompt);
            
            if ($response['success']) {
                return ['success' => true, 'advice' => $response['recommendations']];
            } else {
                // Return default advice if AI fails
                return ['success' => true, 'advice' => [
                    'trends' => [
                        'Oversized blazers are trending for a sophisticated casual look',
                        'Sustainable fashion continues to be important - consider eco-friendly materials',
                        'Vintage and retro styles are making a comeback'
                    ],
                    'advice' => [
                        'Mix and match basics with statement pieces for versatile outfits',
                        'Consider your body type when choosing silhouettes',
                        'Invest in quality timeless pieces that will last multiple seasons'
                    ]
                ]];
            }
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'AI style advice error: ' . $e->getMessage()];
        }
    }
}

// Initialize controller
$wardrobeController = new WardrobeController($conn);

// Handle wardrobe item operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_item'])) {
        $result = $wardrobeController->addItem($_SESSION['user_id'], $_POST);
        
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
        } else {
            $_SESSION['error_message'] = $result['message'];
        }
        
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
        
    } elseif (isset($_POST['delete_item'])) {
        $itemId = intval($_POST['item_id']);
        $result = $wardrobeController->deleteItem($itemId, $_SESSION['user_id']);
        
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
        } else {
            $_SESSION['error_message'] = $result['message'];
        }
        
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
        
    } elseif (isset($_POST['save_outfit'])) {
        $outfit_data = [
            'outfit_name' => $_POST['outfit_name'],
            'description' => $_POST['description'] ?? '',
            'occasion' => $_POST['occasion'],
            'season' => $_POST['season'],
            'items' => json_decode($_POST['outfit_items'], true)
        ];
        
        $result = $wardrobeController->addOutfit($_SESSION['user_id'], $outfit_data);
        
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
        } else {
            $_SESSION['error_message'] = $result['message'];
        }
        
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
        
    } elseif (isset($_POST['delete_outfit'])) {
        $outfitId = intval($_POST['outfit_id']);
        $result = $wardrobeController->deleteOutfit($outfitId, $_SESSION['user_id']);
        
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
        } else {
            $_SESSION['error_message'] = $result['message'];
        }
        
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
        
    } elseif (isset($_POST['get_ai_recommendations'])) {
        // Handle AI outfit recommendations request
        $occasion = $_POST['ai_occasion'] ?? 'casual';
        $season = $_POST['ai_season'] ?? 'all';
        $style = $_POST['ai_style'] ?? 'minimal';
        
        $result = $wardrobeController->getAIOutfitRecommendations($_SESSION['user_id'], $occasion, $season, $style);
        
        if ($result['success']) {
            $_SESSION['ai_recommendations'] = $result['recommendations'];
            $_SESSION['ai_occasion'] = $occasion;
            $_SESSION['ai_season'] = $season;
            $_SESSION['ai_style'] = $style;
        } else {
            $_SESSION['error_message'] = $result['message'];
        }
        
        header("Location: " . $_SERVER['PHP_SELF'] . "#generate");
        exit;
    }
}

// Get AI style advice for trends tab
if (isset($_GET['get_style_advice'])) {
    $adviceResult = $wardrobeController->getAIStyleAdvice($_SESSION['user_id']);
    if ($adviceResult['success']) {
        $_SESSION['style_advice'] = $adviceResult['advice'];
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "#trends");
    exit;
}

// Get data using controllers
$wardrobeResult = $wardrobeController->getItems($_SESSION['user_id']);
$wardrobeItems = $wardrobeResult['success'] ? $wardrobeResult['data'] : [];

$outfitsResult = $wardrobeController->getOutfits($_SESSION['user_id']);
$outfits = $outfitsResult['success'] ? $outfitsResult['data'] : [];

$statsResult = $wardrobeController->getStats($_SESSION['user_id']);
$wardrobeStats = $statsResult['success'] ? $statsResult['data'] : [];

// Get AI recommendations if available
$aiRecommendations = $_SESSION['ai_recommendations'] ?? null;
$aiOccasion = $_SESSION['ai_occasion'] ?? '';
$aiSeason = $_SESSION['ai_season'] ?? '';
$aiStyle = $_SESSION['ai_style'] ?? '';

// Get style advice if available
$styleAdvice = $_SESSION['style_advice'] ?? null;

// Clear session AI data after use
unset($_SESSION['ai_recommendations'], $_SESSION['ai_occasion'], $_SESSION['ai_season'], $_SESSION['ai_style'], $_SESSION['style_advice']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TrendCart - Your AI Fashion Stylist</title>
    <meta name="description" content="TrendCart helps you organize your wardrobe, discover new outfits, and stay on top of fashion trends with AI-powered style recommendations.">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Your existing CSS styles remain exactly the same */
        :root {
            --primary: #FF6B9D;
            --primary-light: #FFA8C5;
            --primary-dark: #E6004C;
            --secondary: #9D4EDD;
            --secondary-light: #C77DFF;
            --accent: #00E5FF;
            --accent-light: #67E8F9;
            --success: #10B981;
            --warning: #F59E0B;
            --info: #3B82F6;
            --vibrant-1: #FF6B6B;
            --vibrant-2: #4ECDC4;
            --vibrant-3: #FFD166;
            --vibrant-4: #6A0572;
            --background: #FFFFFF;
            --card-bg: #F8FAFC;
            --text: #1E293B;
            --text-light: #64748B;
            --border: #E2E8F0;
            --shadow: rgba(0, 0, 0, 0.08);
            --shadow-lg: rgba(0, 0, 0, 0.15);
            --gradient: linear-gradient(135deg, var(--primary), var(--secondary));
            --gradient-vibrant: linear-gradient(135deg, var(--vibrant-1), var(--vibrant-2), var(--vibrant-3));
            --gradient-subtle: linear-gradient(135deg, #F8FAFC, #F1F5F9);
            --radius: 12px;
            --radius-lg: 20px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .dark-mode {
            --primary: #FF6B9D;
            --primary-light: #FFA8C5;
            --secondary: #9D4EDD;
            --accent: #00E5FF;
            --background: #0F172A;
            --card-bg: #1E293B;
            --text: #F1F5F9;
            --text-light: #94A3B8;
            --border: #334155;
            --shadow: rgba(0, 0, 0, 0.3);
            --shadow-lg: rgba(0, 0, 0, 0.4);
            --gradient-subtle: linear-gradient(135deg, #1E293B, #334155);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            line-height: 1.6;
            color: var(--text);
            background-color: var(--background);
            background-image: 
                radial-gradient(circle at 5% 10%, rgba(255, 107, 157, 0.08) 0%, transparent 30%),
                radial-gradient(circle at 95% 90%, rgba(157, 78, 221, 0.08) 0%, transparent 30%);
            transition: var(--transition);
            overflow-x: hidden;
        }

        .app-container {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Header Styles */
        .main-header {
            background: var(--background);
            border-bottom: 1px solid var(--border);
            padding: 1rem 0;
            position: sticky;
            top: 0;
            z-index: 100;
            backdrop-filter: blur(10px);
            background: rgba(255, 255, 255, 0.95);
            box-shadow: 0 2px 20px var(--shadow);
        }

        .dark-mode .main-header {
            background: rgba(15, 23, 42, 0.95);
        }

        .header-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            text-decoration: none;
        }

        .logo-icon {
            width: 45px;
            height: 45px;
            background: var(--gradient);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.25rem;
            box-shadow: 0 4px 12px rgba(255, 107, 157, 0.4);
        }

        .logo-text {
            font-family: 'Playfair Display', serif;
            font-size: 1.75rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .user-welcome {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 500;
            color: var(--text);
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
        }

        /* Navigation */
        .main-nav {
            background: var(--card-bg);
            border-bottom: 1px solid var(--border);
            padding: 0.5rem 0;
            position: sticky;
            top: 73px;
            z-index: 99;
            backdrop-filter: blur(10px);
        }

        .nav-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 2rem;
            display: flex;
            gap: 0.5rem;
            overflow-x: auto;
            scrollbar-width: none;
        }

        .nav-container::-webkit-scrollbar {
            display: none;
        }

        .nav-tab {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: transparent;
            border: none;
            border-radius: var(--radius);
            color: var(--text-light);
            font-weight: 500;
            font-size: 0.9rem;
            cursor: pointer;
            transition: var(--transition);
            white-space: nowrap;
            position: relative;
            overflow: hidden;
        }

        .nav-tab::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: var(--gradient);
            opacity: 0.1;
            transition: left 0.3s;
        }

        .nav-tab:hover::before {
            left: 0;
        }

        .nav-tab:hover {
            color: var(--primary);
            transform: translateY(-2px);
        }

        .nav-tab.active {
            color: var(--primary);
            background: rgba(255, 107, 157, 0.1);
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(255, 107, 157, 0.15);
        }

        .nav-tab i {
            font-size: 1rem;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
            width: 100%;
        }

        .tab-content {
            display: none;
            animation: fadeInUp 0.5s ease;
        }

        .tab-content.active {
            display: block;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Hero Section */
        .hero-section {
            text-align: center;
            padding: 5rem 2rem;
            background: var(--gradient-subtle);
            border-radius: var(--radius-lg);
            margin-bottom: 3rem;
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 30px var(--shadow);
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle at center, rgba(255, 107, 157, 0.1) 0%, transparent 70%);
            animation: float 8s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }

        .hero-title {
            font-family: 'Playfair Display', serif;
            font-size: 4rem;
            font-weight: 800;
            margin-bottom: 1.5rem;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            position: relative;
            line-height: 1.1;
        }

        .hero-subtitle {
            font-size: 1.35rem;
            color: var(--text-light);
            max-width: 700px;
            margin: 0 auto 2.5rem;
            line-height: 1.6;
        }

        /* Cards & Grids */
        .card {
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: 2rem;
            box-shadow: 0 4px 20px var(--shadow);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient);
        }

        .card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px var(--shadow-lg);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2.5rem;
        }

        .section-title {
            font-family: 'Playfair Display', serif;
            font-size: 2.25rem;
            font-weight: 700;
            color: var(--text);
            position: relative;
            display: inline-block;
        }

        .section-title::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 0;
            width: 80px;
            height: 4px;
            background: var(--gradient);
            border-radius: 2px;
        }

        .grid {
            display: grid;
            gap: 2rem;
        }

        .grid-2 {
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
        }

        .grid-3 {
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        }

        .grid-4 {
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 2rem;
            margin: 3rem 0;
        }

        .stat-card {
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 2rem;
            text-align: center;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px var(--shadow);
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .stat-label {
            color: var(--text-light);
            font-size: 1rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
            margin: 3rem 0;
        }

        .action-card {
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 2.5rem 2rem;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .action-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient);
        }

        .action-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px var(--shadow-lg);
        }

        .action-icon {
            width: 80px;
            height: 80px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            box-shadow: 0 8px 20px rgba(255, 107, 157, 0.3);
        }

        .action-card h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
            color: var(--text);
        }

        .action-card p {
            color: var(--text-light);
            font-size: 1rem;
            line-height: 1.6;
        }

        /* Wardrobe Items */
        .wardrobe-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 2rem;
        }

        .wardrobe-item {
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
            transition: var(--transition);
            position: relative;
            box-shadow: 0 4px 15px var(--shadow);
        }

        .wardrobe-item:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 20px 40px var(--shadow-lg);
        }

        .item-image {
            width: 100%;
            height: 200px;
            background: var(--gradient-subtle);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
        }

        .item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: var(--transition);
        }

        .wardrobe-item:hover .item-image img {
            transform: scale(1.1);
        }

        .item-details {
            padding: 1.5rem;
        }

        .item-details h3 {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 0.75rem;
            color: var(--text);
        }

        .item-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
        }

        .item-category {
            font-size: 0.85rem;
            color: var(--text-light);
            background: var(--gradient-subtle);
            padding: 0.35rem 0.75rem;
            border-radius: 20px;
            font-weight: 500;
        }

        .item-cost {
            font-weight: 700;
            color: var(--success);
            font-size: 1.1rem;
        }

        .item-color {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            border: 2px solid var(--border);
            box-shadow: 0 2px 5px var(--shadow);
        }

        /* Outfit Display */
        .outfit-container {
            display: flex;
            flex-direction: column;
            gap: 2rem;
            margin-top: 2rem;
        }

        .outfit-item {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            padding: 1.5rem;
            background: var(--card-bg);
            border-radius: var(--radius);
            border: 1px solid var(--border);
            transition: var(--transition);
            position: relative;
        }

        .outfit-item:hover {
            transform: translateX(10px);
            box-shadow: 0 10px 25px var(--shadow);
        }

        .outfit-images {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .outfit-image {
            width: 80px;
            height: 80px;
            border-radius: var(--radius);
            overflow: hidden;
            flex-shrink: 0;
        }

        .outfit-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .outfit-details {
            flex: 1;
        }

        .outfit-details h4 {
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
            color: var(--text);
        }

        .outfit-meta {
            display: flex;
            gap: 1rem;
            margin-bottom: 0.5rem;
            flex-wrap: wrap;
        }

        .outfit-category {
            font-size: 0.85rem;
            color: var(--text-light);
            background: var(--gradient-subtle);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
        }

        .outfit-occasion {
            font-size: 0.85rem;
            color: var(--text-light);
            background: var(--gradient-subtle);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
        }

        .outfit-actions {
            position: absolute;
            top: 1rem;
            right: 1rem;
            display: flex;
            gap: 0.5rem;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 2rem;
            border: none;
            border-radius: var(--radius);
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 15px var(--shadow);
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn-primary {
            background: var(--gradient);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 25px rgba(255, 107, 157, 0.4);
        }

        .btn-secondary {
            background: var(--card-bg);
            color: var(--text);
            border: 1px solid var(--border);
        }

        .btn-secondary:hover {
            background: var(--border);
            transform: translateY(-3px);
        }

        .btn-outline {
            background: transparent;
            color: var(--primary);
            border: 2px solid var(--primary);
        }

        .btn-outline:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-3px);
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #0da271;
            transform: translateY(-3px);
        }

        .btn-small {
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
        }

        /* Theme Toggle */
        .theme-toggle {
            width: 50px;
            height: 50px;
            border: none;
            border-radius: 50%;
            background: var(--card-bg);
            color: var(--text);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
            border: 1px solid var(--border);
            box-shadow: 0 4px 12px var(--shadow);
        }

        .theme-toggle:hover {
            background: var(--border);
            transform: rotate(15deg) scale(1.1);
        }

        /* Empty States */
        .empty-state {
            text-align: center;
            padding: 5rem 2rem;
            color: var(--text-light);
        }

        .empty-state i {
            font-size: 5rem;
            margin-bottom: 1.5rem;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.75rem;
            margin-bottom: 1rem;
            color: var(--text);
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(5px);
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: var(--card-bg);
            border-radius: var(--radius-lg);
            padding: 2.5rem;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            position: relative;
            animation: modalFadeIn 0.3s ease;
        }

        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: translateY(-30px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .modal-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--text);
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--text-light);
            cursor: pointer;
            transition: var(--transition);
        }

        .close-modal:hover {
            color: var(--primary);
            transform: rotate(90deg);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--text);
        }

        .form-input, .form-select {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--background);
            color: var(--text);
            font-size: 1rem;
            transition: var(--transition);
        }

        .form-input:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(255, 107, 157, 0.1);
        }

        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2rem;
        }

        /* Filter Controls */
        .filter-controls {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .filter-select {
            padding: 0.5rem 1rem;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--card-bg);
            color: var(--text);
            font-size: 0.9rem;
            cursor: pointer;
        }

        /* File Input Styling */
        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            width: 100%;
        }

        .file-input-wrapper input[type=file] {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .file-input-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1rem;
            background: var(--card-bg);
            border: 1px dashed var(--border);
            border-radius: var(--radius);
            color: var(--text-light);
            cursor: pointer;
            transition: var(--transition);
        }

        .file-input-label:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        /* Success Message */
        .success-message {
            background: var(--success);
            color: white;
            padding: 1rem 1.5rem;
            border-radius: var(--radius);
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            animation: slideIn 0.5s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Trend Links */
        .trend-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            margin-top: 0.75rem;
            transition: var(--transition);
        }

        .trend-link:hover {
            color: var(--primary-dark);
            transform: translateX(5px);
        }

        /* Footer */
        .main-footer {
            background: var(--card-bg);
            border-top: 1px solid var(--border);
            padding: 3rem 0 2rem;
            margin-top: 5rem;
        }

        .footer-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 3rem;
            margin-bottom: 2rem;
        }

        .footer-brand {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .footer-logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            text-decoration: none;
            margin-bottom: 1rem;
        }

        .footer-logo-icon {
            width: 40px;
            height: 40px;
            background: var(--gradient);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.1rem;
        }

        .footer-logo-text {
            font-family: 'Playfair Display', serif;
            font-size: 1.5rem;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .footer-description {
            color: var(--text-light);
            line-height: 1.6;
            max-width: 300px;
        }

        .footer-heading {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            color: var(--text);
        }

        .footer-links {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .footer-links a {
            color: var(--text-light);
            text-decoration: none;
            transition: var(--transition);
        }

        .footer-links a:hover {
            color: var(--primary);
            transform: translateX(5px);
        }

        .footer-bottom {
            border-top: 1px solid var(--border);
            padding-top: 2rem;
            text-align: center;
            color: var(--text-light);
        }

        /* AI Recommendations */
        .ai-recommendations {
            margin-top: 2rem;
        }

        .ai-outfit-card {
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            transition: var(--transition);
            position: relative;
            display: flex;
            gap: 1.5rem;
            align-items: flex-start;
        }

        .ai-outfit-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px var(--shadow);
        }

        .outfit-visual {
            flex-shrink: 0;
            width: 200px;
            text-align: center;
        }

        .outfit-image-full {
            width: 150px;
            height: 200px;
            border-radius: var(--radius);
            overflow: hidden;
            margin: 0 auto 1rem;
            border: 2px solid var(--border);
            box-shadow: 0 4px 12px var(--shadow);
        }

        .outfit-image-full img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .outfit-details-full {
            flex: 1;
        }

        .outfit-details-full h4 {
            font-size: 1.3rem;
            margin-bottom: 0.75rem;
            color: var(--text);
        }

        .outfit-details-full p {
            color: var(--text-light);
            margin-bottom: 1rem;
            line-height: 1.5;
        }

        .ai-outfit-items {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .ai-outfit-item {
            background: var(--gradient-subtle);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            color: var(--text);
        }

        .ai-loading {
            text-align: center;
            padding: 3rem;
            color: var(--text-light);
        }

        .ai-loading i {
            font-size: 3rem;
            margin-bottom: 1rem;
            animation: spin 2s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Complete Outfit View */
        .complete-outfit {
            display: flex;
            gap: 2rem;
            margin-bottom: 2rem;
            align-items: flex-start;
        }

        .outfit-preview {
            flex-shrink: 0;
            width: 250px;
            text-align: center;
        }

        .outfit-preview-image {
            width: 200px;
            height: 250px;
            border-radius: var(--radius);
            overflow: hidden;
            margin: 0 auto 1rem;
            border: 2px solid var(--border);
            box-shadow: 0 6px 15px var(--shadow);
        }

        .outfit-preview-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .outfit-info {
            flex: 1;
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .footer-grid {
                grid-template-columns: 1fr 1fr;
                gap: 2rem;
            }
            
            .hero-title {
                font-size: 3.5rem;
            }

            .ai-outfit-card {
                flex-direction: column;
            }

            .outfit-visual {
                width: 100%;
                margin-bottom: 1rem;
            }
        }

        @media (max-width: 768px) {
            .header-content {
                padding: 0 1rem;
            }

            .main-content {
                padding: 1.5rem;
            }

            .hero-title {
                font-size: 2.75rem;
            }

            .hero-subtitle {
                font-size: 1.2rem;
            }

            .nav-container {
                padding: 0 1rem;
            }

            .nav-tab {
                padding: 0.6rem 1.2rem;
                font-size: 0.85rem;
            }

            .grid-2,
            .grid-3,
            .grid-4 {
                grid-template-columns: 1fr;
            }

            .wardrobe-grid {
                grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            }

            .footer-grid {
                grid-template-columns: 1fr;
                gap: 2rem;
            }
            
            .section-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .outfit-item {
                flex-direction: column;
                text-align: center;
            }

            .outfit-images {
                justify-content: center;
            }

            .outfit-actions {
                position: static;
                justify-content: center;
                margin-top: 1rem;
            }

            .complete-outfit {
                flex-direction: column;
            }

            .outfit-preview {
                width: 100%;
            }
        }

        @media (max-width: 480px) {
            .hero-section {
                padding: 3rem 1rem;
            }

            .hero-title {
                font-size: 2.25rem;
            }

            .section-title {
                font-size: 1.75rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .header-actions {
                flex-direction: column;
                gap: 0.5rem;
                align-items: flex-end;
            }

            .modal-content {
                padding: 1.5rem;
            }

            .outfit-image-full {
                width: 120px;
                height: 160px;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Header -->
        <header class="main-header">
            <div class="header-content">
                <a href="#" class="logo">
                    <div class="logo-icon">
                        <i class="fas fa-star"></i>
                    </div>
                    <div class="logo-text">TrendCart</div>
                </a>
                
                <div class="header-actions">
                    <div class="user-welcome">
                        <div class="user-avatar">
                            <i class="fas fa-user"></i>
                        </div>
                        <span>Welcome, <?php echo isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : 'User'; ?>!</span>
                    </div>
                    <button class="theme-toggle" onclick="toggleTheme()">
                        <i class="fas fa-moon"></i>
                    </button>
                    <form action="signout.php" method="POST">
                        <button type="submit" class="btn btn-outline">
                            <i class="fas fa-sign-out-alt"></i>
                            Sign Out
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <!-- Navigation -->
        <nav class="main-nav">
            <div class="nav-container">
                <button class="nav-tab active" onclick="switchTab('home')">
                    <i class="fas fa-home"></i>
                    Dashboard
                </button>
                <button class="nav-tab" onclick="switchTab('wardrobe')">
                    <i class="fas fa-tshirt"></i>
                    My Wardrobe
                </button>
                <button class="nav-tab" onclick="switchTab('outfits')">
                    <i class="fas fa-vest"></i>
                    Saved Outfits
                </button>
                <button class="nav-tab" onclick="switchTab('generate')">
                    <i class="fas fa-magic"></i>
                    Generate Outfit
                </button>
                <button class="nav-tab" onclick="switchTab('trends')">
                    <i class="fas fa-chart-line"></i>
                    Trends
                </button>
                <button class="nav-tab" onclick="switchTab('manage')">
                    <i class="fas fa-cog"></i>
                    Manage Items
                </button>
            </div>
        </nav>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Success Message -->
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></span>
                </div>
            <?php endif; ?>

            <!-- Error Message -->
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="success-message" style="background: var(--warning);">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></span>
                </div>
            <?php endif; ?>

            <!-- Home Tab -->
            <div id="home" class="tab-content active">
                <section class="hero-section">
                    <h1 class="hero-title">Discover Your Style with TrendCart</h1>
                    <p class="hero-subtitle">Your AI-powered fashion assistant that helps you organize your wardrobe, discover new outfits, and stay on top of the latest trends with personalized recommendations.</p>
                    <button class="btn btn-primary" onclick="switchTab('wardrobe')">
                        <i class="fas fa-tshirt"></i>
                        Explore Your Wardrobe
                    </button>
                </section>

                <div class="stats-grid" id="home-stats">
                    <!-- Stats populated by JavaScript -->
                </div>

                <section class="quick-actions">
                    <div class="action-card" onclick="switchTab('generate')">
                        <div class="action-icon">
                            <i class="fas fa-magic"></i>
                        </div>
                        <h3>AI Outfit Generator</h3>
                        <p>Create personalized outfits instantly based on weather, occasion, and your style preferences</p>
                    </div>
                    
                    <div class="action-card" onclick="switchTab('wardrobe')">
                        <div class="action-icon">
                            <i class="fas fa-tshirt"></i>
                        </div>
                        <h3>Digital Wardrobe</h3>
                        <p>Organize and manage all your clothing items with detailed categorization and filters</p>
                    </div>
                    
                    <div class="action-card" onclick="switchTab('trends')">
                        <div class="action-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3>Trend Insights</h3>
                        <p>Stay ahead with real-time fashion trends and personalized style recommendations</p>
                    </div>
                    
                    <div class="action-card" onclick="showAddItemForm()">
                        <div class="action-icon">
                            <i class="fas fa-plus"></i>
                        </div>
                        <h3>Add New Item</h3>
                        <p>Quickly add clothing items to your digital wardrobe with our intuitive interface</p>
                    </div>
                </section>

                <section class="recent-items">
                    <div class="section-header">
                        <h2 class="section-title">Recently Added Items</h2>
                        <button class="btn btn-outline" onclick="switchTab('wardrobe')">
                            View All Items
                            <i class="fas fa-arrow-right"></i>
                        </button>
                    </div>
                    <div class="wardrobe-grid" id="recent-items-grid">
                        <!-- Recent items populated by JavaScript -->
                    </div>
                </section>
            </div>

            <!-- Wardrobe Tab -->
            <div id="wardrobe" class="tab-content">
                <div class="card">
                    <div class="section-header">
                        <h2 class="section-title">My Wardrobe</h2>
                        <button class="btn btn-primary" onclick="showAddItemForm()">
                            <i class="fas fa-plus"></i>
                            Add New Item
                        </button>
                    </div>
                    <div class="filter-controls">
                        <select class="filter-select" id="category-filter" onchange="filterWardrobe()">
                            <option value="all">All Categories</option>
                            <option value="top">Tops</option>
                            <option value="bottom">Bottoms</option>
                            <option value="dress">Dresses</option>
                            <option value="outerwear">Outerwear</option>
                            <option value="shoes">Shoes</option>
                            <option value="accessory">Accessories</option>
                        </select>
                        <select class="filter-select" id="season-filter" onchange="filterWardrobe()">
                            <option value="all">All Seasons</option>
                            <option value="spring">Spring</option>
                            <option value="summer">Summer</option>
                            <option value="fall">Fall</option>
                            <option value="winter">Winter</option>
                            <option value="all">All Seasons</option>
                        </select>
                        <select class="filter-select" id="occasion-filter" onchange="filterWardrobe()">
                            <option value="all">All Occasions</option>
                            <option value="casual">Casual</option>
                            <option value="formal">Formal</option>
                            <option value="party">Party</option>
                            <option value="sport">Sport</option>
                            <option value="business">Business</option>
                        </select>
                    </div>
                    <div class="wardrobe-grid" id="wardrobe-grid">
                        <!-- Wardrobe items populated by JavaScript -->
                    </div>
                </div>
            </div>

            <!-- Outfits Tab -->
            <div id="outfits" class="tab-content">
                <div class="card">
                    <div class="section-header">
                        <h2 class="section-title">Saved Outfits</h2>
                        <button class="btn btn-primary" onclick="generateOutfitIdeas()">
                            <i class="fas fa-plus"></i>
                            Create New Outfit
                        </button>
                    </div>
                    <div class="outfit-container" id="outfits-container">
                        <!-- Saved outfits populated by JavaScript -->
                    </div>
                </div>
            </div>

            <!-- Generate Tab -->
            <div id="generate" class="tab-content">
                <div class="card">
                    <div class="section-header">
                        <h2 class="section-title">AI Outfit Generator</h2>
                    </div>
                    <div id="outfit-generator-content">
                        <div class="form-group">
                            <label class="form-label">Occasion</label>
                            <select class="form-select" id="generate-occasion">
                                <option value="casual">Casual</option>
                                <option value="formal">Formal</option>
                                <option value="party">Party</option>
                                <option value="business">Business</option>
                                <option value="sport">Sport</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Season</label>
                            <select class="form-select" id="generate-season">
                                <option value="spring">Spring</option>
                                <option value="summer">Summer</option>
                                <option value="fall">Fall</option>
                                <option value="winter">Winter</option>
                                <option value="all">All Seasons</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Style Preference</label>
                            <select class="form-select" id="generate-style">
                                <option value="minimal">Minimal</option>
                                <option value="bohemian">Bohemian</option>
                                <option value="classic">Classic</option>
                                <option value="trendy">Trendy</option>
                                <option value="sporty">Sporty</option>
                            </select>
                        </div>
                        <button class="btn btn-primary" onclick="getAIRecommendations()">
                            <i class="fas fa-wand-magic-sparkles"></i>
                            Get AI Recommendations
                        </button>
                        
                        <!-- AI Recommendations Section -->
                        <div class="ai-recommendations" id="ai-recommendations">
                            <?php if ($aiRecommendations): ?>
                                <h3 style="margin-top: 2rem; margin-bottom: 1rem;">AI-Generated Outfit Ideas</h3>
                                <p style="color: var(--text-light); margin-bottom: 1.5rem;">Based on your wardrobe for <?php echo htmlspecialchars($aiOccasion); ?> occasions in <?php echo htmlspecialchars($aiSeason); ?> with a <?php echo htmlspecialchars($aiStyle); ?> style.</p>
                                
                                <?php foreach ($aiRecommendations as $outfit): ?>
                                    <div class="ai-outfit-card">
                                        <div class="outfit-visual">
                                            <div class="outfit-image-full">
                                                <img src="<?php echo htmlspecialchars($outfit['outfit_image']); ?>" alt="<?php echo htmlspecialchars($outfit['name']); ?>">
                                            </div>
                                            <button class="btn btn-success btn-small" onclick="saveAIOutfit('<?php echo htmlspecialchars($outfit['name']); ?>', <?php echo htmlspecialchars(json_encode($outfit['item_ids'])); ?>)">
                                                <i class="fas fa-save"></i>
                                                Save Outfit
                                            </button>
                                        </div>
                                        <div class="outfit-details-full">
                                            <h4><?php echo htmlspecialchars($outfit['name']); ?></h4>
                                            <p><?php echo htmlspecialchars($outfit['description']); ?></p>
                                            <div class="ai-outfit-items">
                                                <?php foreach ($outfit['items'] as $item): ?>
                                                    <span class="ai-outfit-item"><?php echo htmlspecialchars($item); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                
                                <div style="text-align: center; margin-top: 2rem;">
                                    <button class="btn btn-primary" onclick="getAIRecommendations()">
                                        <i class="fas fa-sync-alt"></i>
                                        Get More Recommendations
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="outfit-container" id="generated-outfit">
                            <!-- Generated outfit will appear here -->
                        </div>
                    </div>
                </div>
            </div>

            <!-- Trends Tab -->
            <div id="trends" class="tab-content">
                <div class="card">
                    <div class="section-header">
                        <h2 class="section-title">Fashion Trends & Insights</h2>
                        <button class="btn btn-primary" onclick="getAIStyleAdvice()">
                            <i class="fas fa-robot"></i>
                            Get AI Style Advice
                        </button>
                    </div>
                    <div id="trends-content">
                        <?php if ($styleAdvice): ?>
                            <div class="ai-recommendations">
                                <h3 style="margin-bottom: 1.5rem;">Personalized Style Advice</h3>
                                
                                <div class="ai-outfit-card">
                                    <h4>Current Trends</h4>
                                    <ul style="color: var(--text-light); margin-left: 1.5rem;">
                                        <?php foreach ($styleAdvice['trends'] as $trend): ?>
                                            <li style="margin-bottom: 0.5rem;"><?php echo htmlspecialchars($trend); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                                
                                <div class="ai-outfit-card">
                                    <h4>Style Tips for You</h4>
                                    <ul style="color: var(--text-light); margin-left: 1.5rem;">
                                        <?php foreach ($styleAdvice['advice'] as $tip): ?>
                                            <li style="margin-bottom: 0.5rem;"><?php echo htmlspecialchars($tip); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="stats-grid">
                                <div class="stat-card">
                                    <div class="stat-number">72%</div>
                                    <div class="stat-label">Sustainable Fashion</div>
                                    <p style="margin-top: 1rem; font-size: 0.9rem; color: var(--text-light);">Consumers prefer eco-friendly brands</p>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-number">+45%</div>
                                    <div class="stat-label">Vintage Style</div>
                                    <p style="margin-top: 1rem; font-size: 0.9rem; color: var(--text-light);">Increase in searches for vintage items</p>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-number">#1</div>
                                    <div class="stat-label">Oversized Blazers</div>
                                    <p style="margin-top: 1rem; font-size: 0.9rem; color: var(--text-light);">Top trending item this season</p>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="wardrobe-grid">
                            <!-- Trend items would go here -->
                        </div>
                    </div>
                </div>
            </div>

            <!-- Manage Tab -->
            <div id="manage" class="tab-content">
                <div class="card">
                    <div class="section-header">
                        <h2 class="section-title">Manage Wardrobe Items</h2>
                        <button class="btn btn-primary" onclick="showAddItemForm()">
                            <i class="fas fa-plus"></i>
                            Add New Item
                        </button>
                    </div>
                    <div class="wardrobe-grid" id="management-grid">
                        <!-- Management items populated by JavaScript -->
                    </div>
                </div>
            </div>

        </main>

        <!-- Add Item Modal -->
        <div class="modal" id="add-item-modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title">Add New Item</h2>
                    <button class="close-modal" onclick="closeModal('add-item-modal')">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="POST" id="add-item-form" enctype="multipart/form-data">
                    <input type="hidden" name="add_item" value="1">
                    <div class="form-group">
                        <label class="form-label" for="item_name">Item Name</label>
                        <input type="text" class="form-input" id="item_name" name="item_name" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="category">Category</label>
                        <select class="form-select" id="category" name="category" required>
                            <option value="top">Top</option>
                            <option value="bottom">Bottom</option>
                            <option value="dress">Dress</option>
                            <option value="outerwear">Outerwear</option>
                            <option value="shoes">Shoes</option>
                            <option value="accessory">Accessory</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="color">Color</label>
                        <input type="color" class="form-input" id="color" name="color" value="#3b82f6" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="condition">Condition</label>
                        <select class="form-select" id="condition" name="condition" required>
                            <option value="new">New</option>
                            <option value="good">Good</option>
                            <option value="fair">Fair</option>
                            <option value="poor">Poor</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cost">Cost ($)</label>
                        <input type="number" class="form-input" id="cost" name="cost" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="season">Season</label>
                        <select class="form-select" id="season" name="season" required>
                            <option value="spring">Spring</option>
                            <option value="summer">Summer</option>
                            <option value="fall">Fall</option>
                            <option value="winter">Winter</option>
                            <option value="all">All Seasons</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="occasion">Occasion</label>
                        <select class="form-select" id="occasion" name="occasion" required>
                            <option value="casual">Casual</option>
                            <option value="formal">Formal</option>
                            <option value="party">Party</option>
                            <option value="sport">Sport</option>
                            <option value="business">Business</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="item_image">Item Image</label>
                        <div class="file-input-wrapper">
                            <input type="file" id="item_image" name="item_image" accept="image/*">
                            <div class="file-input-label">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <span>Choose an image or drag & drop</span>
                            </div>
                        </div>
                        <small style="color: var(--text-light); margin-top: 0.5rem; display: block;">If no image is selected, a default image will be generated based on category and color.</small>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('add-item-modal')">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Item</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Save Outfit Modal -->
        <div class="modal" id="save-outfit-modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title">Save This Outfit</h2>
                    <button class="close-modal" onclick="closeModal('save-outfit-modal')">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="POST" id="save-outfit-form">
                    <input type="hidden" name="save_outfit" value="1">
                    <input type="hidden" id="outfit_items" name="outfit_items">
                    <div class="form-group">
                        <label class="form-label" for="outfit_name">Outfit Name</label>
                        <input type="text" class="form-input" id="outfit_name" name="outfit_name" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="description">Description (Optional)</label>
                        <textarea class="form-input" id="description" name="description" rows="3"></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="occasion">Occasion</label>
                        <select class="form-select" id="occasion" name="occasion" required>
                            <option value="casual">Casual</option>
                            <option value="formal">Formal</option>
                            <option value="party">Party</option>
                            <option value="sport">Sport</option>
                            <option value="business">Business</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="season">Season</label>
                        <select class="form-select" id="season" name="season" required>
                            <option value="spring">Spring</option>
                            <option value="summer">Summer</option>
                            <option value="fall">Fall</option>
                            <option value="winter">Winter</option>
                            <option value="all">All Seasons</option>
                        </select>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('save-outfit-modal')">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Outfit</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Footer -->
        <footer class="main-footer">
            <div class="footer-content">
                <div class="footer-grid">
                    <div class="footer-brand">
                        <a href="#" class="footer-logo">
                            <div class="footer-logo-icon">
                                <i class="fas fa-star"></i>
                            </div>
                            <div class="footer-logo-text">TrendCart</div>
                        </a>
                        <p class="footer-description">
                            Your AI-powered fashion assistant that helps you discover your unique style and organize your wardrobe effortlessly.
                        </p>
                    </div>
                    
                    <div class="footer-section">
                        <h3 class="footer-heading">Features</h3>
                        <div class="footer-links">
                            <a href="#">Wardrobe Management</a>
                            <a href="#">AI Outfit Generator</a>
                            <a href="#">Style Recommendations</a>
                            <a href="#">Trend Insights</a>
                        </div>
                    </div>
                    
                    <div class="footer-section">
                        <h3 class="footer-heading">Company</h3>
                        <div class="footer-links">
                            <a href="#">About Us</a>
                            <a href="#">Careers</a>
                            <a href="#">Blog</a>
                            <a href="#">Press</a>
                        </div>
                    </div>
                    
                    <div class="footer-section">
                        <h3 class="footer-heading">Support</h3>
                        <div class="footer-links">
                            <a href="#">Help Center</a>
                            <a href="#">Contact Us</a>
                            <a href="#">Privacy Policy</a>
                            <a href="#">Terms of Service</a>
                        </div>
                    </div>
                </div>
                
                <div class="footer-bottom">
                    <p>&copy; 2024 TrendCart. Your AI-Powered Fashion Stylist. All rights reserved.</p>
                </div>
            </div>
        </footer>
    </div>

    <script>
        // Theme management
        function toggleTheme() {
            document.body.classList.toggle('dark-mode');
            const themeToggle = document.querySelector('.theme-toggle i');
            if (document.body.classList.contains('dark-mode')) {
                themeToggle.className = 'fas fa-sun';
                localStorage.setItem('theme', 'dark');
            } else {
                themeToggle.className = 'fas fa-moon';
                localStorage.setItem('theme', 'light');
            }
        }

        // Load saved theme
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme === 'dark') {
            document.body.classList.add('dark-mode');
            document.querySelector('.theme-toggle i').className = 'fas fa-sun';
        }

        // Tab switching
        function switchTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all tabs
            document.querySelectorAll('.nav-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab content
            document.getElementById(tabName).classList.add('active');
            
            // Add active class to clicked tab
            event.currentTarget.classList.add('active');
            
            // Update content based on tab
            updateTabContent(tabName);
        }

        function updateTabContent(tabName) {
            switch(tabName) {
                case 'home':
                    updateHomeStats();
                    showRecentItems();
                    break;
                case 'wardrobe':
                    renderWardrobe();
                    break;
                case 'outfits':
                    renderSavedOutfits();
                    break;
                case 'generate':
                    // Already has static content
                    break;
                case 'trends':
                    // Already has static content
                    break;
                case 'manage':
                    renderManagementView();
                    break;
            }
        }

        function updateHomeStats() {
            const statsContainer = document.getElementById('home-stats');
            const totalItems = <?php echo count($wardrobeItems); ?>;
            const totalValue = <?php echo array_sum(array_column($wardrobeItems, 'cost')); ?>;
            const tops = <?php echo count(array_filter($wardrobeItems, function($item) { return $item['category'] === 'top'; })); ?>;
            const bottoms = <?php echo count(array_filter($wardrobeItems, function($item) { return $item['category'] === 'bottom'; })); ?>;
            const shoes = <?php echo count(array_filter($wardrobeItems, function($item) { return $item['category'] === 'shoes'; })); ?>;
            
            statsContainer.innerHTML = `
                <div class="stat-card">
                    <div class="stat-number">${totalItems}</div>
                    <div class="stat-label">Total Items</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">$${totalValue.toFixed(2)}</div>
                    <div class="stat-label">Total Value</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">${tops}</div>
                    <div class="stat-label">Tops</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">${bottoms}</div>
                    <div class="stat-label">Bottoms</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">${shoes}</div>
                    <div class="stat-label">Shoes</div>
                </div>
            `;
        }

        function showRecentItems() {
            const recentContainer = document.getElementById('recent-items-grid');
            const recentItems = <?php echo json_encode(array_slice($wardrobeItems, 0, 6)); ?>;
            
            if (recentItems.length === 0) {
                recentContainer.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-tshirt"></i>
                        <h3>No items yet</h3>
                        <p>Start building your wardrobe by adding your first item</p>
                        <button class="btn btn-primary" onclick="showAddItemForm()">
                            <i class="fas fa-plus"></i>
                            Add Your First Item
                        </button>
                    </div>
                `;
                return;
            }
            
            recentContainer.innerHTML = recentItems.map(item => `
                <div class="wardrobe-item">
                    <div class="item-image">
                        <img src="${item.image_data}" alt="${item.name}">
                    </div>
                    <div class="item-details">
                        <h3>${item.name}</h3>
                        <div class="item-meta">
                            <span class="item-category">${item.category}</span>
                            <span class="item-cost">$${parseFloat(item.cost).toFixed(2)}</span>
                        </div>
                        <div class="item-color" style="background-color: ${item.color}"></div>
                    </div>
                </div>
            `).join('');
        }

        function renderWardrobe() {
            const wardrobeGrid = document.getElementById('wardrobe-grid');
            const wardrobeItems = <?php echo json_encode($wardrobeItems); ?>;
            
            if (wardrobeItems.length === 0) {
                wardrobeGrid.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-tshirt"></i>
                        <h3>Your wardrobe is empty</h3>
                        <p>Add some items to get started with your fashion assistant</p>
                        <button class="btn btn-primary" onclick="showAddItemForm()">
                            <i class="fas fa-plus"></i>
                            Add Your First Item
                        </button>
                    </div>
                `;
                return;
            }
            
            wardrobeGrid.innerHTML = wardrobeItems.map(item => `
                <div class="wardrobe-item">
                    <div class="item-image">
                        <img src="${item.image_data}" alt="${item.name}">
                    </div>
                    <div class="item-details">
                        <h3>${item.name}</h3>
                        <div class="item-meta">
                            <span class="item-category">${item.category}</span>
                            <span class="item-cost">$${parseFloat(item.cost).toFixed(2)}</span>
                        </div>
                        <div class="item-color" style="background-color: ${item.color}"></div>
                    </div>
                </div>
            `).join('');
        }

        function filterWardrobe() {
            const categoryFilter = document.getElementById('category-filter').value;
            const seasonFilter = document.getElementById('season-filter').value;
            const occasionFilter = document.getElementById('occasion-filter').value;
            
            const wardrobeItems = <?php echo json_encode($wardrobeItems); ?>;
            const filteredItems = wardrobeItems.filter(item => {
                return (categoryFilter === 'all' || item.category === categoryFilter) &&
                       (seasonFilter === 'all' || item.season === seasonFilter || item.season === 'all') &&
                       (occasionFilter === 'all' || item.occasion === occasionFilter);
            });
            
            const wardrobeGrid = document.getElementById('wardrobe-grid');
            
            if (filteredItems.length === 0) {
                wardrobeGrid.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-search"></i>
                        <h3>No items found</h3>
                        <p>Try adjusting your filters or add new items to your wardrobe</p>
                        <button class="btn btn-primary" onclick="showAddItemForm()">
                            <i class="fas fa-plus"></i>
                            Add New Item
                        </button>
                    </div>
                `;
                return;
            }
            
            wardrobeGrid.innerHTML = filteredItems.map(item => `
                <div class="wardrobe-item">
                    <div class="item-image">
                        <img src="${item.image_data}" alt="${item.name}">
                    </div>
                    <div class="item-details">
                        <h3>${item.name}</h3>
                        <div class="item-meta">
                            <span class="item-category">${item.category}</span>
                            <span class="item-cost">$${parseFloat(item.cost).toFixed(2)}</span>
                        </div>
                        <div class="item-color" style="background-color: ${item.color}"></div>
                    </div>
                </div>
            `).join('');
        }

        function renderSavedOutfits() {
            const outfitsContainer = document.getElementById('outfits-container');
            const savedOutfits = <?php echo json_encode($outfits); ?>;
            const wardrobeItems = <?php echo json_encode($wardrobeItems); ?>;
            
            if (!savedOutfits || savedOutfits.length === 0) {
                outfitsContainer.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-vest"></i>
                        <h3>No saved outfits yet</h3>
                        <p>Generate and save your first outfit to see it here</p>
                        <button class="btn btn-primary" onclick="switchTab('generate')">
                            <i class="fas fa-magic"></i>
                            Generate Outfit
                        </button>
                    </div>
                `;
                return;
            }
            
            outfitsContainer.innerHTML = savedOutfits.map(outfit => {
                // Get the actual item objects from the outfit item IDs
                const outfitItems = outfit.items.map(itemId => 
                    wardrobeItems.find(item => item.id == itemId)
                ).filter(item => item); // Remove any undefined items
                
                return `
                    <div class="outfit-item">
                        <div class="outfit-images">
                            ${outfitItems.map(item => `
                                <div class="outfit-image">
                                    <img src="${item.image_data}" alt="${item.name}">
                                </div>
                            `).join('')}
                        </div>
                        <div class="outfit-details">
                            <h4>${outfit.name}</h4>
                            <div class="outfit-meta">
                                <span class="outfit-occasion">${outfit.occasion}</span>
                                <span class="outfit-category">${outfit.season}</span>
                            </div>
                            <p>${outfit.description || 'No description'}</p>
                            <p><strong>Items:</strong> ${outfitItems.map(item => item.name).join(', ')}</p>
                        </div>
                        <div class="outfit-actions">
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="delete_outfit" value="1">
                                <input type="hidden" name="outfit_id" value="${outfit.id}">
                                <button type="submit" class="btn btn-outline btn-small" onclick="return confirm('Are you sure you want to delete this outfit?')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                `;
            }).join('');
        }

        // Get AI recommendations
        function getAIRecommendations() {
            const occasion = document.getElementById('generate-occasion').value;
            const season = document.getElementById('generate-season').value;
            const style = document.getElementById('generate-style').value;
            
            // Show loading state
            const recommendationsContainer = document.getElementById('ai-recommendations');
            recommendationsContainer.innerHTML = `
                <div class="ai-loading">
                    <i class="fas fa-spinner"></i>
                    <h3>Generating AI Outfit Ideas</h3>
                    <p>Our AI stylist is creating personalized outfit recommendations based on your wardrobe...</p>
                </div>
            `;
            
            // Submit form to get AI recommendations
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '';
            
            const occasionInput = document.createElement('input');
            occasionInput.type = 'hidden';
            occasionInput.name = 'ai_occasion';
            occasionInput.value = occasion;
            
            const seasonInput = document.createElement('input');
            seasonInput.type = 'hidden';
            seasonInput.name = 'ai_season';
            seasonInput.value = season;
            
            const styleInput = document.createElement('input');
            styleInput.type = 'hidden';
            styleInput.name = 'ai_style';
            styleInput.value = style;
            
            const submitInput = document.createElement('input');
            submitInput.type = 'hidden';
            submitInput.name = 'get_ai_recommendations';
            submitInput.value = '1';
            
            form.appendChild(occasionInput);
            form.appendChild(seasonInput);
            form.appendChild(styleInput);
            form.appendChild(submitInput);
            
            document.body.appendChild(form);
            form.submit();
        }

        // Get AI style advice
        function getAIStyleAdvice() {
            window.location.href = '?get_style_advice=1';
        }

        // Save AI-generated outfit
        function saveAIOutfit(outfitName, outfitItems) {
            // Store the outfit items in a hidden field
            document.getElementById('outfit_items').value = JSON.stringify(outfitItems);
            
            // Pre-fill the outfit name
            document.getElementById('outfit_name').value = outfitName;
            
            // Show the save outfit modal
            document.getElementById('save-outfit-modal').classList.add('active');
        }

        function generateOutfit() {
            const occasion = document.getElementById('generate-occasion').value;
            const season = document.getElementById('generate-season').value;
            const style = document.getElementById('generate-style').value;
            
            const wardrobeItems = <?php echo json_encode($wardrobeItems); ?>;
            const generatedOutfit = document.getElementById('generated-outfit');
            
            if (wardrobeItems.length < 2) {
                generatedOutfit.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-tshirt"></i>
                        <h3>Not enough items</h3>
                        <p>Add more items to your wardrobe to generate outfits</p>
                        <button class="btn btn-primary" onclick="showAddItemForm()">
                            <i class="fas fa-plus"></i>
                            Add More Items
                        </button>
                    </div>
                `;
                return;
            }
            
            // Filter items by occasion and season
            const filteredItems = wardrobeItems.filter(item => {
                return (item.occasion === occasion || item.occasion === 'casual') &&
                       (item.season === season || item.season === 'all');
            });
            
            if (filteredItems.length < 2) {
                generatedOutfit.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-search"></i>
                        <h3>No matching items</h3>
                        <p>No items match your selected criteria. Try different filters.</p>
                    </div>
                `;
                return;
            }
            
            // Create an outfit
            const tops = filteredItems.filter(item => item.category === 'top' || item.category === 'dress');
            const bottoms = filteredItems.filter(item => item.category === 'bottom');
            const shoes = filteredItems.filter(item => item.category === 'shoes');
            const outerwear = filteredItems.filter(item => item.category === 'outerwear');
            const accessories = filteredItems.filter(item => item.category === 'accessory');
            
            if (tops.length === 0 || (bottoms.length === 0 && tops.filter(t => t.category !== 'dress').length > 0) || shoes.length === 0) {
                generatedOutfit.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-tshirt"></i>
                        <h3>Incomplete wardrobe</h3>
                        <p>Your wardrobe doesn't have enough variety for a complete outfit with these filters</p>
                    </div>
                `;
                return;
            }
            
            // Select random items for the outfit
            const top = tops[Math.floor(Math.random() * tops.length)];
            let bottom = null;
            if (top.category !== 'dress') {
                bottom = bottoms[Math.floor(Math.random() * bottoms.length)];
            }
            const shoe = shoes[Math.floor(Math.random() * shoes.length)];
            let outer = null;
            if (outerwear.length > 0) {
                outer = outerwear[Math.floor(Math.random() * outerwear.length)];
            }
            let accessory = null;
            if (accessories.length > 0) {
                accessory = accessories[Math.floor(Math.random() * accessories.length)];
            }
            
            // Store the outfit items for saving
            const outfitItems = [top];
            if (bottom) outfitItems.push(bottom);
            if (outer) outfitItems.push(outer);
            if (accessory) outfitItems.push(accessory);
            outfitItems.push(shoe);
            
            generatedOutfit.innerHTML = `
                <div class="outfit-item">
                    <div class="outfit-images">
                        ${outfitItems.map(item => `
                            <div class="outfit-image">
                                <img src="${item.image_data}" alt="${item.name}">
                            </div>
                        `).join('')}
                    </div>
                    <div class="outfit-details">
                        <h4>Your Generated Outfit</h4>
                        <div class="outfit-meta">
                            <span class="outfit-category">${style} Style</span>
                            <span class="outfit-occasion">${occasion}</span>
                        </div>
                        <p><strong>Top:</strong> ${top.name}</p>
                        ${bottom ? `<p><strong>Bottom:</strong> ${bottom.name}</p>` : ''}
                        ${outer ? `<p><strong>Outerwear:</strong> ${outer.name}</p>` : ''}
                        ${accessory ? `<p><strong>Accessory:</strong> ${accessory.name}</p>` : ''}
                        <p><strong>Shoes:</strong> ${shoe.name}</p>
                        <div style="margin-top: 1rem; display: flex; gap: 0.5rem; flex-wrap: wrap;">
                            <button class="btn btn-primary btn-small" onclick="generateOutfit()">
                                <i class="fas fa-sync-alt"></i>
                                Generate Another
                            </button>
                            <button class="btn btn-success btn-small" onclick="saveOutfit(${JSON.stringify(outfitItems)})">
                                <i class="fas fa-save"></i>
                                Save This Outfit
                            </button>
                        </div>
                    </div>
                </div>
            `;
        }

        function saveOutfit(outfitItems) {
            // Store the outfit items in a hidden field
            document.getElementById('outfit_items').value = JSON.stringify(outfitItems.map(item => item.id));
            
            // Pre-fill the outfit name
            const occasion = document.getElementById('generate-occasion').value;
            const season = document.getElementById('generate-season').value;
            const style = document.getElementById('generate-style').value;
            document.getElementById('outfit_name').value = `${style} ${occasion} Outfit`;
            
            // Show the save outfit modal
            document.getElementById('save-outfit-modal').classList.add('active');
        }

        function renderManagementView() {
            const managementGrid = document.getElementById('management-grid');
            const wardrobeItems = <?php echo json_encode($wardrobeItems); ?>;
            
            if (wardrobeItems.length === 0) {
                managementGrid.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-cog"></i>
                        <h3>No items to manage</h3>
                        <p>Add some items to track their condition and cost</p>
                        <button class="btn btn-primary" onclick="showAddItemForm()">
                            <i class="fas fa-plus"></i>
                            Add Your First Item
                        </button>
                    </div>
                `;
                return;
            }
            
            managementGrid.innerHTML = wardrobeItems.map(item => `
                <div class="wardrobe-item">
                    <div class="item-image">
                        <img src="${item.image_data}" alt="${item.name}">
                    </div>
                    <div class="item-details">
                        <h3>${item.name}</h3>
                        <div class="item-meta">
                            <span class="item-category">${item.category}</span>
                            <span class="item-cost">$${parseFloat(item.cost).toFixed(2)}</span>
                        </div>
                        <div class="item-color" style="background-color: ${item.color}"></div>
                        <div style="margin-top: 1rem; display: flex; gap: 0.5rem;">
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="delete_item" value="1">
                                <input type="hidden" name="item_id" value="${item.id}">
                                <button type="submit" class="btn btn-outline btn-small" onclick="return confirm('Are you sure you want to delete this item?')">
                                    <i class="fas fa-trash"></i>
                                    Delete
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            `).join('');
        }

        function showAddItemForm() {
            document.getElementById('add-item-modal').classList.add('active');
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }

        function generateOutfitIdeas() {
            switchTab('generate');
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                if (event.target === modal) {
                    modal.classList.remove('active');
                }
            });
        }

        // File input preview
        document.addEventListener('DOMContentLoaded', function() {
            const fileInputs = document.querySelectorAll('input[type="file"]');
            fileInputs.forEach(input => {
                input.addEventListener('change', function() {
                    const label = this.nextElementSibling;
                    if (this.files && this.files[0]) {
                        label.innerHTML = `<i class="fas fa-check"></i> ${this.files[0].name}`;
                    } else {
                        label.innerHTML = `<i class="fas fa-cloud-upload-alt"></i> Choose an image or drag & drop`;
                    }
                });
            });
        });

        // Initialize the app
        document.addEventListener('DOMContentLoaded', function() {
            updateHomeStats();
            showRecentItems();
        });
    </script>
</body>
</html>