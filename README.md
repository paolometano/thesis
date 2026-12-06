
flowchart TD
    A["Users"] --> B["Web Interface"]

    B --> C["PHP Backend"]

    C --> D["Authentication and Session Management"]
    C --> E["Academic Advising Modules"]

    E --> F["Rules Engine"]
    F --> G["Prerequisite Checking"]
    F --> H["Grade Evaluation"]
    F --> I["Risk Classification"]

    D --> J[("MySQL Database")]
    G --> J
    H --> J
    I --> J

    E --> K["Program Head Dashboard"]
    E --> L["Teacher Portal"]

    L --> M["Grade Entry"]
    M --> J
    K --> N["Student Academic Records"]
    K --> O["Advising Reports"]
