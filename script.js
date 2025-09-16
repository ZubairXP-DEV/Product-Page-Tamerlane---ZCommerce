// API Configuration
const API_BASE_URL = 'http://localhost:8000/api';
const PRODUCTS_PER_PAGE = 30;
const ZOHO_STORE_BASE_URL = 'https://storepreview-846256935.zohostorecontent.com/zcms/preview/products/c246ffa0d9';

// Product data - will be loaded from API
let products = [];
let apiPagination = null;
let apiStats = null;
let currentPage = 1;
let isLoading = false;

// Image loading optimization
let imageCache = new Map();
let imagePreloadQueue = [];
let isPreloading = false;

// Loading overlay functions
function showLoadingOverlay(message = "Loading products...") {
  const loadingText = loadingOverlay.querySelector('.loading-text');
  loadingText.textContent = message;
  loadingOverlay.classList.add('active');
  document.body.style.overflow = 'hidden';
}

function hideLoadingOverlay() {
  loadingOverlay.classList.remove('active');
  document.body.style.overflow = '';
}

// Generate Zoho store URL for product
function getZohoStoreUrl(itemId) {
  return `${ZOHO_STORE_BASE_URL}/${itemId}`;
}

// Handle product card click
function handleProductCardClick(itemId) {
  const url = getZohoStoreUrl(itemId);
  window.open(url, '_blank');
}

// Optimized image loading with caching (using database image_type directly)
function preloadImage(src) {
  return new Promise((resolve, reject) => {
    // Check cache first
    if (imageCache.has(src)) {
      resolve(imageCache.get(src));
      return;
    }

    const img = new Image();
    img.onload = () => {
      imageCache.set(src, src);
      resolve(src);
    };
    
    img.onerror = () => {
      // Since we're using database image_type, if it fails, just reject
      // No need to try multiple formats as we already know the correct one
      reject(new Error('Image not found or failed to load'));
    };
    
    img.src = src;
  });
}

// Enhanced image error handler using database image_type
function handleImageError(imgElement) {
  // Since we're using database image_type field, if the image fails to load,
  // it means the file doesn't exist or there's a network issue
  // No need to try multiple formats as we already know the correct one from database
  
  console.warn('Image failed to load:', imgElement.src);
  setPlaceholderImage(imgElement);
}

// Helper function to set placeholder image
function setPlaceholderImage(imgElement) {
  // Prevent infinite error loops
  imgElement.onerror = null;
  
  // Set the placeholder image
  imgElement.src = './assets/images/no-image-placeholder.svg';
  
  // Add CSS class for styling
  imgElement.classList.add('no-image-placeholder');
  
  // Update alt text
  imgElement.alt = 'No image available';
}

// Batch preload images for better performance
function preloadImagesForProducts(products) {
  if (isPreloading) return;
  
  isPreloading = true;
  const imagePromises = [];
  
  products.forEach(product => {
    if (product.image && !imageCache.has(product.image)) {
      imagePromises.push(
        preloadImage(product.image).catch(() => {
          // Silently fail for preloading - the error handler will handle it when needed
        })
      );
    }
  });
  
  Promise.allSettled(imagePromises).finally(() => {
    isPreloading = false;
  });
}

// Optimized image loading with intersection observer for better lazy loading
function createOptimizedImageElement(src, alt, className) {
  const img = document.createElement('img');
  img.alt = alt;
  img.className = className;
  img.loading = 'lazy';
  img.onerror = function() { handleImageError(this); };
  
  // Use cached image if available
  if (imageCache.has(src)) {
    img.src = src;
  } else {
    // Set a temporary transparent placeholder
    img.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgZmlsbD0iI2Y1ZjVmNSIvPjwvc3ZnPg==';
    
    // Preload the actual image
    preloadImage(src)
      .then((validSrc) => {
        img.src = validSrc;
      })
      .catch(() => {
        setPlaceholderImage(img);
      });
  }
  
  return img;
}

// API Service Functions
async function fetchProducts(page = 1, limit = PRODUCTS_PER_PAGE, filters = {}, showLoader = true) {
  try {
    isLoading = true;
    if (showLoader) {
      showLoadingOverlay();
    }
    
    const params = new URLSearchParams({
      page: page.toString(),
      limit: limit.toString(),
      ...filters
    });
    
    const response = await fetch(`${API_BASE_URL}/products?${params}`);
    
    if (!response.ok) {
      throw new Error(`HTTP error! status: ${response.status}`);
    }
    
    const data = await response.json();
    
    if (data.success) {
      // Map API response to our product structure
      products = data.data.products.map(mapApiProductToLocal);
      apiPagination = data.data.pagination;
      apiStats = data.data.stats;
      currentPage = page;
      
      return {
        products,
        pagination: apiPagination,
        stats: apiStats
      };
    } else {
      throw new Error('API returned unsuccessful response');
    }
  } catch (error) {
    console.error('Error fetching products:', error);
    // Fallback to empty array on error
    products = [];
    apiPagination = null;
    apiStats = null;
    return { products: [], pagination: null, stats: null };
  } finally {
    isLoading = false;
    if (showLoader) {
      hideLoadingOverlay();
    }
  }
}

// Map API product structure to local structure
function mapApiProductToLocal(apiProduct) {
  return {
    id: apiProduct.item_id,
    name: apiProduct.name || apiProduct.item_name,
    image: getProductImage(apiProduct),
    grade: mapGradingStatus(apiProduct.cf_grading_status),
    quantity: formatQuantity(apiProduct.available_stock || apiProduct.stock_on_hand),
    defect: false, // This would need to be determined from API data
    environment: mapEnvironment(apiProduct.cf_environment),
    productType: mapProductType(apiProduct.cf_product),
    process: mapProcess(apiProduct.cf_process),
    rate: parseFloat(apiProduct.rate) || 0,
    status: apiProduct.status,
    sku: apiProduct.sku,
    createdTime: apiProduct.created_time,
    lastModifiedTime: apiProduct.last_modified_time
  };
}

// Helper functions for mapping API fields
function getProductImage(apiProduct) {
  // Check if image exists in assets folder
  const itemId = apiProduct.item_id;
  if (itemId) {
    let imageFormat = 'jpg'; // Default fallback
    
    // Use database image_type field directly - this is the most reliable source
    if (apiProduct.image_type) {
      const imageType = apiProduct.image_type.toLowerCase();
      
      // Extract the actual file extension from the image_type field
      if (imageType.includes('png')) {
        imageFormat = 'png';
      } else if (imageType.includes('jpeg') || imageType.includes('jpg')) {
        imageFormat = 'jpg';
      } else if (imageType.includes('svg')) {
        imageFormat = 'svg';
      } else if (imageType.includes('webp')) {
        imageFormat = 'webp';
      } else if (imageType.includes('gif')) {
        imageFormat = 'gif';
      } else if (imageType.includes('bmp')) {
        imageFormat = 'bmp';
      } else {
        // Log unknown image types for debugging
        console.log(`Unknown image_type for ${itemId}: ${imageType}, using default jpg`);
      }
    } else if (apiProduct.image_name) {
      // Fallback: extract format from image name if image_type is not available
      const imageNameMatch = apiProduct.image_name.match(/\.(jpg|jpeg|png|svg|webp|gif|bmp)$/i);
      if (imageNameMatch) {
        imageFormat = imageNameMatch[1].toLowerCase();
        // Normalize jpeg to jpg for consistency
        if (imageFormat === 'jpeg') imageFormat = 'jpg';
      }
    }
    
    // Create the image path using the determined format
    const imagePath = `./assets/images/${itemId}.${imageFormat}`;
    
    // Cache the format for this item for faster subsequent access
    const cacheKey = `format_${itemId}`;
    imageCache.set(cacheKey, imageFormat);
    
    return imagePath;
  }
  
  // Fallback to our custom placeholder if no item_id
  return "./assets/images/no-image-placeholder.svg";
}

function mapGradingStatus(gradingStatus) {
  // Map grading status to grade format
  const gradeMap = {
    'Ungraded': 'B+',
    'A+': 'A+',
    'A': 'A',
    'A-': 'A-',
    'B+': 'B+',
    'B': 'B'
  };
  return gradeMap[gradingStatus] || 'B+';
}

function formatQuantity(stock) {
  if (!stock) return '0g';
  const numStock = parseFloat(stock);
  if (numStock >= 1000) {
    return `${(numStock / 1000).toFixed(1)}kg`;
  }
  return `${numStock.toFixed(0)}g`;
}

function mapEnvironment(environment) {
  const envMap = {
    'Other': 'indoor',
    'Indoor': 'indoor',
    'Outdoor': 'outdoor',
    'Greenhouse': 'hoop-house',
    'Hoop House': 'hoop-house'
  };
  return envMap[environment] || 'indoor';
}

function mapProductType(productType) {
  const typeMap = {
    'Other': 'a-flower',
    'Flower': 'a-flower',
    'Trim': 'trim',
    'Concentrate': 'concentrate',
    'Extract': 'extract'
  };
  return typeMap[productType] || 'a-flower';
}

function mapProcess(process) {
  const processMap = {
    'Other': 'trimmed-machine',
    'Machine Trimmed': 'trimmed-machine',
    'Hand Trimmed': 'trimmed-scissor',
    'Farm Cut': 'farm-cut'
  };
  return processMap[process] || 'trimmed-machine';
}

// DOM Elements
const mobileFilterToggle = document.getElementById("mobileFilterToggle");
const filtersSidebar = document.getElementById("filtersSidebar");
const productsGrid = document.getElementById("productsGrid");
const viewButtons = document.querySelectorAll(".view-btn");
const filterTitles = document.querySelectorAll(".filter-title");
const prevBtn = document.getElementById("prevBtn");
const nextBtn = document.getElementById("nextBtn");
const pageInfo = document.getElementById("pageInfo");
const loadingOverlay = document.getElementById("loadingOverlay");
const mobileFilterBtn = document.getElementById("mobileFilterBtn");
const mobileSortBtn = document.getElementById("mobileSortBtn");
const mobileCloseBtn = document.getElementById("mobileCloseBtn");
const mobileViewItems = document.getElementById("mobileViewItems");
const mobileFilterBack = document.getElementById("mobileFilterBack");
const mobileAllOption = document.getElementById("mobileAllOption");
const sortModal = document.getElementById("sortModal");
const sortModalClose = document.getElementById("sortModalClose");

// State
let currentView = "grid";
let displayedProducts = PRODUCTS_PER_PAGE;
let filteredProducts = [];
let currentMobileFilter = null;
let isMobileFilterExpanded = false;
let currentSort = ""; // Track current sort selection

// Initialize the application
async function init() {
  setupEventListeners();
  await loadInitialProducts();
}

// Load initial products from API
async function loadInitialProducts() {
  try {
    const result = await fetchProducts(1, PRODUCTS_PER_PAGE, {}, true);
    filteredProducts = [...products];
    renderProducts();
    updateProductCount();
    updatePaginationControls();
    updateClearAllButtonVisibility();
    
    // Preload images for next page in background for faster pagination
    preloadNextPageImages();
  } catch (error) {
    console.error('Failed to load initial products:', error);
    // Show error state or fallback
    productsGrid.innerHTML = '<div class="error-message">Failed to load products. Please try again later.</div>';
  }
}

// Preload images for next page to improve pagination performance
function preloadNextPageImages() {
  if (!apiPagination || !apiPagination.has_next) return;
  
  // Get next page products (if we have them in memory)
  const nextPageStart = displayedProducts;
  const nextPageEnd = nextPageStart + PRODUCTS_PER_PAGE;
  const nextPageProducts = products.slice(nextPageStart, nextPageEnd);
  
  if (nextPageProducts.length > 0) {
    // Preload next page images with low priority
    setTimeout(() => {
      preloadImagesForProducts(nextPageProducts);
    }, 1000); // Delay to not interfere with current page loading
  }
}

// Setup event listeners
function setupEventListeners() {
  // Mobile filter toggle
  mobileFilterToggle.addEventListener("click", toggleMobileFilters);

  mobileFilterBtn.addEventListener("click", toggleMobileFilters);
  mobileCloseBtn.addEventListener("click", closeMobileFilters);
  mobileViewItems.addEventListener("click", closeMobileFilters);

  // Mobile sort functionality
  mobileSortBtn.addEventListener("click", openSortModal);
  sortModalClose.addEventListener("click", closeSortModal);

  // Sort modal options
  const sortOptions = document.querySelectorAll(".sort-option");
  sortOptions.forEach((option) => {
    option.addEventListener("click", (e) => {
      handleMobileSort(e.target.dataset.value);
      closeSortModal();
    });
  });

  // Mobile filter back button
  mobileFilterBack.addEventListener("click", () => {
    exitMobileFilterView();
  });

  // Close mobile filters when clicking outside
  document.addEventListener("click", (e) => {
    if (
      !filtersSidebar.contains(e.target) &&
      !mobileFilterToggle.contains(e.target) &&
      !mobileFilterBtn.contains(e.target)
    ) {
      filtersSidebar.classList.remove("active");
    }

    // Close sort modal when clicking outside
    if (
      sortModal.classList.contains("active") &&
      !sortModal.contains(e.target) &&
      !mobileSortBtn.contains(e.target)
    ) {
      closeSortModal();
    }
  });

  // View toggle buttons
  viewButtons.forEach((btn) => {
    btn.addEventListener("click", () => {
      const view = btn.dataset.view;
      setView(view);
    });
  });

  filterTitles.forEach((title) => {
    title.addEventListener("click", (e) => {
      if (window.innerWidth <= 768) {
        // Mobile behavior - show individual filter view
        const filterName =
          title.textContent.trim().split(" ")[0] +
          " " +
          title.textContent.trim().split(" ")[1];
        showMobileFilterView(filterName, title.parentElement);
      } else {
        // Desktop behavior - collapse/expand
        const section = title.parentElement;
        section.classList.toggle("collapsed");
      }
    });
  });

  // Filter checkboxes
  const filterCheckboxes = document.querySelectorAll(
    '.filter-option input[type="checkbox"]'
  );
  filterCheckboxes.forEach((checkbox) => {
    checkbox.addEventListener("change", (e) => {
      // Prevent the checkbox from being unchecked if there's an error
      const isChecked = e.target.checked;
      const checkboxElement = e.target;
      
      // Apply filters with error handling
      applyFilters().catch((error) => {
        console.error('Filter application failed:', error);
        // Restore the checkbox state if filter fails
        checkboxElement.checked = isChecked;
      });
      
      updateClearAllButtonVisibility();
    });
  });

  // Add Clear All Filters functionality
  addClearAllFiltersButton();

  // Search input with debouncing
  const searchInput = document.querySelector(".search-input");
  let searchTimeout;
  searchInput.addEventListener("input", (e) => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
      handleSearch(e);
      updateClearAllButtonVisibility();
    }, 500); // 500ms delay
  });

  // Sort dropdown
  const sortDropdown = document.querySelector(".sort-dropdown");
  sortDropdown.addEventListener("change", handleSort);

  // Pagination buttons
  prevBtn.addEventListener("click", goToPreviousPage);
  nextBtn.addEventListener("click", goToNextPage);

  setupDualRangeSlider("price", 0.04, 18.0);
  setupDualRangeSlider("quantity", 55, 263496);
  
  // Add event listeners for range sliders to trigger filtering
  setupRangeSliderFiltering();
}

function toggleMobileFilters() {
  filtersSidebar.classList.toggle("active");
  if (filtersSidebar.classList.contains("active")) {
    document.body.style.overflow = "hidden";
  } else {
    document.body.style.overflow = "";
    exitMobileFilterView();
  }
}

function closeMobileFilters() {
  filtersSidebar.classList.remove("active");
  document.body.style.overflow = "";
  exitMobileFilterView();
}

function showMobileFilterView(filterName, filterSection) {
  currentMobileFilter = filterSection;
  isMobileFilterExpanded = true;

  // Hide all filter sections except the selected one
  const allFilterSections = document.querySelectorAll(".filter-section");
  allFilterSections.forEach((section) => {
    if (section !== filterSection) {
      section.style.display = "none";
    } else {
      section.style.display = "block";
      section.classList.remove("collapsed");
    }
  });

  // Show back button and update title
  mobileFilterBack.style.display = "flex";
  document.getElementById("filterBackTitle").textContent = filterName;

  // Show all option
  mobileAllOption.style.display = "flex";
}

function exitMobileFilterView() {
  if (!isMobileFilterExpanded) return;

  isMobileFilterExpanded = false;
  currentMobileFilter = null;

  // Show all filter sections
  const allFilterSections = document.querySelectorAll(".filter-section");
  allFilterSections.forEach((section) => {
    section.style.display = "block";
  });

  // Hide back button and all option
  mobileFilterBack.style.display = "none";
  mobileAllOption.style.display = "none";
}

function openSortModal() {
  sortModal.classList.add("active");
  document.body.style.overflow = "hidden";
}

function closeSortModal() {
  sortModal.classList.remove("active");
  document.body.style.overflow = "";
}

function handleMobileSort(sortValue) {
  // Update the desktop dropdown to match
  const sortDropdown = document.querySelector(".sort-dropdown");
  sortDropdown.value = sortValue;

  // Apply the sort (this will now use database-level sorting)
  handleSortByValue(sortValue);
}

// Set view (grid/list)
function setView(view) {
  currentView = view;
  viewButtons.forEach((btn) => {
    btn.classList.toggle("active", btn.dataset.view === view);
  });

  if (view === "list") {
    productsGrid.classList.add("list-view");
  } else {
    productsGrid.classList.remove("list-view");
  }
}

// Render products with optimized image loading
function renderProducts() {
  const productsToShow = filteredProducts.slice(0, displayedProducts);

  // Preload images for current products
  preloadImagesForProducts(productsToShow);

  // Create optimized image elements
  const createProductHTML = (product, isListView = false) => {
    const imageClass = isListView ? 'list-product-image' : 'product-image';
    const imageSrc = imageCache.has(product.image) ? product.image : 
      'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgZmlsbD0iI2Y1ZjVmNSIvPjx0ZXh0IHg9IjUwIiB5PSI1NSIgZm9udC1zaXplPSIxMiIgZmlsbD0iIzk5OSIgdGV4dC1hbmNob3I9Im1pZGRsZSI+TG9hZGluZy4uLjwvdGV4dD48L3N2Zz4=';
    
    return isListView ? `
      <div class="product-list-item" data-product-id="${product.id}" onclick="handleProductCardClick('${product.id}')">
          <div class="list-image-container">
              <img src="${imageSrc}" alt="${product.name}" class="${imageClass}" loading="lazy" onerror="handleImageError(this);" data-original-src="${product.image}">
          </div>
          <div class="list-product-info">
              <h3 class="list-product-name">${product.name}</h3>
          </div>
      </div>
    ` : `
      <div class="product-card" data-product-id="${product.id}" onclick="handleProductCardClick('${product.id}')">
          <div class="product-image-container">
              <img src="${imageSrc}" alt="${product.name}" class="${imageClass}" loading="lazy" onerror="handleImageError(this);" data-original-src="${product.image}">
          </div>
          <div class="product-info">
              <h3 class="product-name">${product.name}</h3>
              <div class="product-details">
                  <span class="product-grade">Grade: ${product.grade}</span>
                  <span class="product-quantity">${product.quantity}</span>
              </div>
          </div>
      </div>
    `;
  };

  if (currentView === "list") {
    productsGrid.innerHTML = productsToShow
      .map(product => createProductHTML(product, true))
      .join("");
  } else {
    productsGrid.innerHTML = productsToShow
      .map(product => createProductHTML(product, false))
      .join("");
  }

  // Apply optimized image loading with intersection observer
  setTimeout(() => {
    const images = productsGrid.querySelectorAll('img[data-original-src]');
    
    // Use Intersection Observer for better performance
    if ('IntersectionObserver' in window) {
      const imageObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            const img = entry.target;
            const originalSrc = img.getAttribute('data-original-src');
            
            if (!imageCache.has(originalSrc)) {
              preloadImage(originalSrc)
                .then(validSrc => {
                  if (img.src !== validSrc) {
                    img.src = validSrc;
                  }
                })
                .catch(() => {
                  setPlaceholderImage(img);
                });
            } else {
              img.src = originalSrc;
            }
            
            observer.unobserve(img);
          }
        });
      }, {
        rootMargin: '50px' // Start loading 50px before image comes into view
      });
      
      images.forEach(img => imageObserver.observe(img));
    } else {
      // Fallback for older browsers
      images.forEach(img => {
        const originalSrc = img.getAttribute('data-original-src');
        if (!imageCache.has(originalSrc)) {
          preloadImage(originalSrc)
            .then(validSrc => {
              if (img.src !== validSrc) {
                img.src = validSrc;
              }
            })
            .catch(() => {
              setPlaceholderImage(img);
            });
        }
      });
    }
  }, 0);

  // Update viewed count
  const viewedCount = document.querySelector(".viewed-count");
  if (apiPagination) {
    const totalProducts = apiPagination.total_records;
    const viewedProducts = Math.min(displayedProducts, filteredProducts.length);
    viewedCount.textContent = `You've viewed ${viewedProducts} of ${totalProducts} products`;
  } else {
    viewedCount.textContent = `You've viewed ${Math.min(
      displayedProducts,
      filteredProducts.length
    )} of ${filteredProducts.length} products`;
  }

  // Update pagination controls
  updatePaginationControls();
}

// Apply filters
async function applyFilters() {
  const activeFilters = getActiveFilters();
  
  try {
    // Reset to first page when filtering
    currentPage = 1;
    
    // Convert local filter format to API format
    const apiFilters = convertFiltersToApiFormat(activeFilters);
    
    // Maintain current sort when filtering
    if (currentSort) {
      apiFilters.sort = currentSort;
    }
    
    showLoadingOverlay("Applying filters...");
    const result = await fetchProducts(1, PRODUCTS_PER_PAGE, apiFilters, false);
    
    filteredProducts = [...products];
    displayedProducts = filteredProducts.length;
    renderProducts();
    updateProductCount();
    updatePaginationControls();
    updateClearAllButtonVisibility();
    hideLoadingOverlay();
  } catch (error) {
    console.error('Filter failed:', error);
    hideLoadingOverlay();
    
    // Show user-friendly error message
    const productsGrid = document.getElementById('productsGrid');
    productsGrid.innerHTML = `
      <div style="text-align: center; padding: 40px; color: #666;">
        <p>Failed to apply filters. Please try again.</p>
        <button onclick="location.reload()" style="margin-top: 10px; padding: 8px 16px; background: #007cba; color: white; border: none; border-radius: 4px; cursor: pointer;">
          Reload Page
        </button>
      </div>
    `;
    
    // Re-throw error for checkbox handler
    throw error;
  }
}

// Convert local filter format to API format
function convertFiltersToApiFormat(activeFilters) {
  const apiFilters = {};
  
  for (const [category, values] of Object.entries(activeFilters)) {
    if (values.length === 0) continue;
    
    switch (category) {
      case "environment":
        // Map local environment values to API values
        const envMap = {
          'indoor': 'Indoor',
          'outdoor': 'Outdoor', 
          'hoop-house': 'Greenhouse',
          'concentrate': 'Other',
          'extract': 'Other',
          'na': 'Other'
        };
        apiFilters.environment = values.map(v => envMap[v] || v).join(',');
        break;
        
      case "product-type":
        // Map local product type values to API values
        const typeMap = {
          'a-flower': 'Flower',
          'b-flower': 'Flower',
          'ab-mix': 'Flower',
          'trim': 'Trim',
          'concentrate': 'Concentrate',
          'extract': 'Extract',
          'clone': 'Other',
          'crude': 'Other',
          'crumble': 'Other',
          'distillate': 'Other',
          'extract-material': 'Extract',
          'fresh-frozen': 'Other',
          'kief': 'Other',
          'live-resin': 'Other',
          'mixed-material': 'Other',
          'other': 'Other',
          'pre-roll': 'Other',
          'pressed-rosin': 'Other',
          'wax': 'Other'
        };
        apiFilters.product_type = values.map(v => typeMap[v] || v).join(',');
        break;
        
      case "process":
        // Map local process values to API values
        const processMap = {
          'trimmed-machine': 'Machine Trimmed',
          'trimmed-scissor': 'Hand Trimmed',
          'farm-cut': 'Farm Cut',
          'bucked-shucked': 'Other',
          'ethanol': 'Other',
          'hydrocarbon': 'Other',
          'pressed-hash': 'Other',
          'untrimmed': 'Other'
        };
        apiFilters.process = values.map(v => processMap[v] || v).join(',');
        break;
        
      case "grade":
        // Pass grade values directly to API
        apiFilters.grade = values.join(',');
        break;
        
      case "defect":
        // Pass defect values directly to API
        apiFilters.defect = values.join(',');
        break;
        
      case "thc":
        // Pass THC values directly to API
        apiFilters.thc = values.join(',');
        break;
        
      case "potency":
        // Pass potency values directly to API
        apiFilters.potency = values.join(',');
        break;
        
      case "pesticide":
        // Pass pesticide values directly to API
        apiFilters.pesticide = values.join(',');
        break;
        
      case "heavy-metals":
        // Pass heavy metals values directly to API
        apiFilters.heavy_metals = values.join(',');
        break;
        
      case "microbial":
        // Pass microbial values directly to API
        apiFilters.microbial = values.join(',');
        break;
    }
  }
  
  // Handle price range from dual-range slider
  const priceMin = document.getElementById('priceMin').value;
  const priceMax = document.getElementById('priceMax').value;
  if (priceMin && parseFloat(priceMin) > 0.04) {
    apiFilters.price_min = priceMin;
  }
  if (priceMax && parseFloat(priceMax) < 18.00) {
    apiFilters.price_max = priceMax;
  }
  
  // Handle quantity range from dual-range slider
  const quantityMin = document.getElementById('quantityMin').value;
  const quantityMax = document.getElementById('quantityMax').value;
  if (quantityMin && parseFloat(quantityMin) > 55) {
    apiFilters.quantity_min = quantityMin;
  }
  if (quantityMax && parseFloat(quantityMax) < 263496) {
    apiFilters.quantity_max = quantityMax;
  }
  
  return apiFilters;
}

// Get active filters
function getActiveFilters() {
  const filters = {};
  const checkboxes = document.querySelectorAll(
    '.filter-option input[type="checkbox"]:checked'
  );

  checkboxes.forEach((checkbox) => {
    const name = checkbox.name;
    const value = checkbox.value;

    if (!filters[name]) {
      filters[name] = [];
    }
    filters[name].push(value);
  });

  return filters;
}

// Handle search
async function handleSearch(e) {
  const searchTerm = e.target.value.toLowerCase();

  try {
    // Reset to first page when searching
    currentPage = 1;
    const filters = searchTerm ? { search: searchTerm } : {};
    
    // Maintain current sort when searching
    if (currentSort) {
      filters.sort = currentSort;
    }
    
    const loadingMessage = searchTerm ? `Searching for "${searchTerm}"...` : "Loading products...";
    
    showLoadingOverlay(loadingMessage);
    const result = await fetchProducts(1, PRODUCTS_PER_PAGE, filters, false);
    
    filteredProducts = [...products];
    displayedProducts = filteredProducts.length;
    renderProducts();
    updateProductCount();
    updatePaginationControls();
    hideLoadingOverlay();
  } catch (error) {
    console.error('Search failed:', error);
    hideLoadingOverlay();
  }
}

// Handle sort
function handleSort(e) {
  handleSortByValue(e.target.value);
}

async function handleSortByValue(sortValue) {
  try {
    // Update current sort state
    currentSort = sortValue;
    
    // Reset to first page when sorting
    currentPage = 1;
    
    // Get current active filters
    const activeFilters = getActiveFilters();
    const apiFilters = convertFiltersToApiFormat(activeFilters);
    
    // Add sort parameter to API filters
    apiFilters.sort = sortValue;
    
    // Show loading with sort-specific message
    let sortMessage = "Sorting products...";
    switch (sortValue) {
      case "price-high-low":
        sortMessage = "Sorting by price (high to low)...";
        break;
      case "price-low-high":
        sortMessage = "Sorting by price (low to high)...";
        break;
      case "grade-high-low":
        sortMessage = "Sorting by grade (high to low)...";
        break;
      case "grade-low-high":
        sortMessage = "Sorting by grade (low to high)...";
        break;
    }
    
    showLoadingOverlay(sortMessage);
    const result = await fetchProducts(1, PRODUCTS_PER_PAGE, apiFilters, false);
    
    filteredProducts = [...products];
    displayedProducts = filteredProducts.length;
    renderProducts();
    updateProductCount();
    updatePaginationControls();
    hideLoadingOverlay();
    
  } catch (error) {
    console.error('Sort failed:', error);
    hideLoadingOverlay();
    
    // Show error message
    const productsGrid = document.getElementById('productsGrid');
    productsGrid.innerHTML = `
      <div style="text-align: center; padding: 40px; color: #666;">
        <p>Failed to sort products. Please try again.</p>
        <button onclick="location.reload()" style="margin-top: 10px; padding: 8px 16px; background: #007cba; color: white; border: none; border-radius: 4px; cursor: pointer;">
          Reload Page
        </button>
      </div>
    `;
  }
}

// Go to next page
async function goToNextPage() {
  if (isLoading || !apiPagination || !apiPagination.has_next) {
    return;
  }
  
  try {
    const nextPage = currentPage + 1;
    showLoadingOverlay(`Loading page ${nextPage}...`);
    
    // Maintain current filters and sort when paginating
    const activeFilters = getActiveFilters();
    const apiFilters = convertFiltersToApiFormat(activeFilters);
    
    // Add current sort if exists
    if (currentSort) {
      apiFilters.sort = currentSort;
    }
    
    const result = await fetchProducts(nextPage, PRODUCTS_PER_PAGE, apiFilters, false);
    
    filteredProducts = [...products];
    displayedProducts = filteredProducts.length;
    
    renderProducts();
    updateProductCount();
    updatePaginationControls();
    hideLoadingOverlay();
  } catch (error) {
    console.error('Failed to load next page:', error);
    hideLoadingOverlay();
  }
}

// Go to previous page
async function goToPreviousPage() {
  if (isLoading || !apiPagination || !apiPagination.has_prev) {
    return;
  }
  
  try {
    const prevPage = currentPage - 1;
    showLoadingOverlay(`Loading page ${prevPage}...`);
    
    // Maintain current filters and sort when paginating
    const activeFilters = getActiveFilters();
    const apiFilters = convertFiltersToApiFormat(activeFilters);
    
    // Add current sort if exists
    if (currentSort) {
      apiFilters.sort = currentSort;
    }
    
    const result = await fetchProducts(prevPage, PRODUCTS_PER_PAGE, apiFilters, false);
    
    filteredProducts = [...products];
    displayedProducts = filteredProducts.length;
    
    renderProducts();
    updateProductCount();
    updatePaginationControls();
    hideLoadingOverlay();
  } catch (error) {
    console.error('Failed to load previous page:', error);
    hideLoadingOverlay();
  }
}

// Update pagination controls
function updatePaginationControls() {
  if (apiPagination) {
    // Update page info
    pageInfo.textContent = `Page ${apiPagination.current_page} of ${apiPagination.total_pages}`;
    
    // Update button states
    prevBtn.disabled = !apiPagination.has_prev || isLoading;
    nextBtn.disabled = !apiPagination.has_next || isLoading;
    
    // Update button styles
    prevBtn.classList.toggle('disabled', !apiPagination.has_prev || isLoading);
    nextBtn.classList.toggle('disabled', !apiPagination.has_next || isLoading);
  }
}

// Update product count
function updateProductCount() {
  const productCount = document.querySelector(".products-count");
  if (apiStats) {
    productCount.textContent = `${apiStats.total_products} products`;
  } else {
    productCount.textContent = `${filteredProducts.length} products`;
  }
}

// Initialize the application when DOM is loaded
document.addEventListener("DOMContentLoaded", init);

// Add keyboard navigation support
document.addEventListener("keydown", (e) => {
  if (e.key === "Escape") {
    if (filtersSidebar.classList.contains("active")) {
      closeMobileFilters();
    }
    if (sortModal.classList.contains("active")) {
      closeSortModal();
    }
  }
});

window.addEventListener("resize", () => {
  if (window.innerWidth > 768) {
    exitMobileFilterView();
    closeMobileFilters();
    closeSortModal();
  }
});

// Add smooth scrolling for better UX
function smoothScrollTo(element) {
  element.scrollIntoView({
    behavior: "smooth",
    block: "start",
  });
}

// Export functions for potential dynamic integration
window.MarketplaceApp = {
  products,
  renderProducts,
  applyFilters,
  handleSearch,
  handleSort,
};

// Setup dual-range slider
function setupDualRangeSlider(type, min, max) {
  const minSlider = document.getElementById(`${type}SliderMin`);
  const maxSlider = document.getElementById(`${type}SliderMax`);
  const minInput = document.getElementById(`${type}Min`);
  const maxInput = document.getElementById(`${type}Max`);
  const rangeTrack = document.getElementById(`${type}Range`);

  function updateSlider() {
    const minVal = Number.parseFloat(minSlider.value);
    const maxVal = Number.parseFloat(maxSlider.value);

    // Ensure min doesn't exceed max
    if (minVal >= maxVal) {
      minSlider.value = (maxVal - 0.01).toFixed(2);
    }

    // Ensure max doesn't go below min
    if (maxVal <= minVal) {
      maxSlider.value = (minVal + 0.01).toFixed(2);
    }

    const minPercent = ((minSlider.value - min) / (max - min)) * 100;
    const maxPercent = ((maxSlider.value - min) / (max - min)) * 100;

    rangeTrack.style.left = minPercent + "%";
    rangeTrack.style.width = maxPercent - minPercent + "%";

    // Update input values
    minInput.value = minSlider.value;
    maxInput.value = maxSlider.value;
  }

  function updateFromInput() {
    const minVal = Number.parseFloat(minInput.value);
    const maxVal = Number.parseFloat(maxInput.value);

    // Validate input values
    if (minVal >= min && minVal <= max) {
      minSlider.value = minVal.toFixed(2);
    }
    if (maxVal >= min && maxVal <= max) {
      maxSlider.value = maxVal.toFixed(2);
    }

    updateSlider();
  }

  // Event listeners for sliders
  minSlider.addEventListener("input", updateSlider);
  maxSlider.addEventListener("input", updateSlider);

  // Event listeners for inputs
  minInput.addEventListener("input", updateFromInput);
  maxInput.addEventListener("input", updateFromInput);
  minInput.addEventListener("blur", updateFromInput);
  maxInput.addEventListener("blur", updateFromInput);

  // Initial update
  updateSlider();
}

// Add Clear All Filters functionality
function addClearAllFiltersButton() {
  // Create clear all button
  const clearAllBtn = document.createElement('button');
  clearAllBtn.className = 'clear-all-filters-btn';
  clearAllBtn.innerHTML = `
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
      <line x1="18" y1="6" x2="6" y2="18"></line>
      <line x1="6" y1="6" x2="18" y2="18"></line>
    </svg>
    Clear All Filters
  `;
  clearAllBtn.style.cssText = `
    display: none;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    margin: 16px;
    background: #f5f5f5;
    border: 1px solid #ddd;
    border-radius: 4px;
    color: #666;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.2s ease;
  `;
  
  clearAllBtn.addEventListener('click', clearAllFilters);
  
  // Insert at the top of filters container
  const filtersContainer = document.querySelector('.filters-container');
  filtersContainer.insertBefore(clearAllBtn, filtersContainer.firstChild);
  
  // Show/hide button based on active filters
  updateClearAllButtonVisibility();
}

// Clear all active filters
async function clearAllFilters() {
  try {
    showLoadingOverlay("Clearing filters...");
    
    // Reset all checkboxes
    const checkboxes = document.querySelectorAll('.filter-option input[type="checkbox"]');
    checkboxes.forEach(checkbox => {
      checkbox.checked = false;
    });
    
    // Reset price range sliders
    const priceMin = document.getElementById('priceMin');
    const priceMax = document.getElementById('priceMax');
    const priceSliderMin = document.getElementById('priceSliderMin');
    const priceSliderMax = document.getElementById('priceSliderMax');
    
    if (priceMin && priceMax && priceSliderMin && priceSliderMax) {
      priceMin.value = '0.04';
      priceMax.value = '18.00';
      priceSliderMin.value = '0.04';
      priceSliderMax.value = '18.00';
      
      // Update price range visual
      const priceRange = document.getElementById('priceRange');
      if (priceRange) {
        priceRange.style.left = '0%';
        priceRange.style.width = '100%';
      }
    }
    
    // Reset quantity range sliders
    const quantityMin = document.getElementById('quantityMin');
    const quantityMax = document.getElementById('quantityMax');
    const quantitySliderMin = document.getElementById('quantitySliderMin');
    const quantitySliderMax = document.getElementById('quantitySliderMax');
    
    if (quantityMin && quantityMax && quantitySliderMin && quantitySliderMax) {
      quantityMin.value = '55';
      quantityMax.value = '263496';
      quantitySliderMin.value = '55';
      quantitySliderMax.value = '263496';
      
      // Update quantity range visual
      const quantityRange = document.getElementById('quantityRange');
      if (quantityRange) {
        quantityRange.style.left = '0%';
        quantityRange.style.width = '100%';
      }
    }
    
    // Clear search input
    const searchInput = document.querySelector('.search-input');
    if (searchInput) {
      searchInput.value = '';
    }
    
    // Reset sort dropdown to default
    const sortDropdown = document.querySelector('.sort-dropdown');
    if (sortDropdown) {
      sortDropdown.value = 'grade-high-low'; // Reset to default sort
    }
    currentSort = ''; // Clear current sort state
    
    // Reload products without filters
    currentPage = 1;
    const result = await fetchProducts(1, PRODUCTS_PER_PAGE, {}, false);
    
    filteredProducts = [...products];
    displayedProducts = filteredProducts.length;
    renderProducts();
    updateProductCount();
    updatePaginationControls();
    updateClearAllButtonVisibility();
    hideLoadingOverlay();
    
  } catch (error) {
    console.error('Failed to clear filters:', error);
    hideLoadingOverlay();
  }
}

// Update Clear All button visibility
function updateClearAllButtonVisibility() {
  const clearAllBtn = document.querySelector('.clear-all-filters-btn');
  if (!clearAllBtn) return;
  
  const activeFilters = getActiveFilters();
  const hasActiveFilters = Object.keys(activeFilters).some(key => activeFilters[key].length > 0);
  
  // Check if price or quantity ranges are not at default values
  const priceMin = document.getElementById('priceMin');
  const priceMax = document.getElementById('priceMax');
  const quantityMin = document.getElementById('quantityMin');
  const quantityMax = document.getElementById('quantityMax');
  const searchInput = document.querySelector('.search-input');
  
  const hasPriceFilter = (priceMin && parseFloat(priceMin.value) > 0.04) || 
                        (priceMax && parseFloat(priceMax.value) < 18.00);
  const hasQuantityFilter = (quantityMin && parseFloat(quantityMin.value) > 55) || 
                           (quantityMax && parseFloat(quantityMax.value) < 263496);
  const hasSearchFilter = searchInput && searchInput.value.trim().length > 0;
  
  const shouldShow = hasActiveFilters || hasPriceFilter || hasQuantityFilter || hasSearchFilter;
  clearAllBtn.style.display = shouldShow ? 'flex' : 'none';
}

// Setup range slider filtering
function setupRangeSliderFiltering() {
  // Add debounced filtering for price range
  let priceFilterTimeout;
  const priceInputs = document.querySelectorAll('#priceMin, #priceMax, #priceSliderMin, #priceSliderMax');
  priceInputs.forEach(input => {
    input.addEventListener('input', () => {
      clearTimeout(priceFilterTimeout);
      priceFilterTimeout = setTimeout(() => {
        applyFilters();
        updateClearAllButtonVisibility();
      }, 500);
    });
  });
  
  // Add debounced filtering for quantity range
  let quantityFilterTimeout;
  const quantityInputs = document.querySelectorAll('#quantityMin, #quantityMax, #quantitySliderMin, #quantitySliderMax');
  quantityInputs.forEach(input => {
    input.addEventListener('input', () => {
      clearTimeout(quantityFilterTimeout);
      quantityFilterTimeout = setTimeout(() => {
        applyFilters();
        updateClearAllButtonVisibility();
      }, 500);
    });
  });
}

